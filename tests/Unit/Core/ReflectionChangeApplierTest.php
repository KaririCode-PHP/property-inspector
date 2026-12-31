<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Tests\Unit\Core;

use DateTimeImmutable;
use InvalidArgumentException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Exception\ChangeRejectedException;
use KaririCode\PropertyInspector\Tests\Fixture\Counter;
use KaririCode\PropertyInspector\Tests\Fixture\DynamicProfile;
use KaririCode\PropertyInspector\Tests\Fixture\GuardedName;
use KaririCode\PropertyInspector\Tests\Fixture\Newsletter;
use KaririCode\PropertyInspector\Tests\Fixture\Profile;
use KaririCode\PropertyInspector\Tests\Fixture\RedeclaredTenant;
use KaririCode\PropertyInspector\Tests\Fixture\ShadowChild;
use KaririCode\PropertyInspector\Tests\Fixture\SignUp;
use KaririCode\PropertyInspector\Tests\Fixture\Suit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use ReflectionClass;
use ReflectionException;
use ReflectionProperty;
use TypeError;

#[CoversClass(ReflectionChangeApplier::class)]
#[CoversClass(ChangeRejectedException::class)]
final class ReflectionChangeApplierTest extends TestCase
{
    // ── semantics of Contract\Inspection\PropertyChangeApplier (contract SPEC-001 §2.4) ──

    #[Test]
    public function reviewPreservesUnsetDefaults(): void
    {
        $source = new class {
            public string $name = 'old';
            public string $label = 'default';
            public $other = null;
        };
        unset($source->label, $source->other);
        $copy = new ReflectionChangeApplier()->applyChanges($source, ['name' => 'new']);
        self::assertSame(['name' => 'new'], get_object_vars($copy));
    }

    #[Test]
    public function theCopyHoldsTheChangesAndTheReadonlyOriginalIsUntouched(): void
    {
        $signUp = self::signUp();

        $copy = new ReflectionChangeApplier()->applyChanges($signUp, ['email' => 'a@b.org', 'name' => 'Walmir']);

        self::assertNotSame($signUp, $copy);
        self::assertSame(['a@b.org', 'Walmir', 30], [$copy->email, $copy->name(), $copy->age]);
        self::assertSame([' A@B.org ', ' Walmir '], [$signUp->email, $signUp->name()]);
    }

    #[Test]
    public function unchangedStateIsCopiedIncludingAParentsPrivateProperties(): void
    {
        $copy = new ReflectionChangeApplier()->applyChanges(self::signUp(), ['age' => 31]);

        self::assertSame(31, $copy->age);
        self::assertSame(' acme ', $copy->tenant());
        self::assertSame('created', $copy->audit(), 'Account::$audit is invisible to SignUp::getProperties()');
    }

    #[Test]
    public function anInheritedProtectedPropertyCanBeChanged(): void
    {
        $signUp = self::signUp();

        $copy = new ReflectionChangeApplier()->applyChanges($signUp, ['tenant' => 'acme']);

        self::assertSame(['acme', ' acme '], [$copy->tenant(), $signUp->tenant()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aParentsPrivatePropertyCannotBeNamed(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(self::signUp(), ['audit' => 'forged']);
            self::fail('a parent\'s private property is not part of the class\'s view');
        } catch (ChangeRejectedException $fault) {
            self::assertInstanceOf(Configuration::class, $fault);
            self::assertSame(2520, $fault->getCode());
            self::assertInstanceOf(ReflectionException::class, $fault->getPrevious());
        }
    }

    #[Test]
    public function aChangeRunsTheSetHookAndACopiedValueDoesNot(): void
    {
        $original = new Newsletter('A@B.org');
        $applier = new ReflectionChangeApplier();

        $copied = $applier->applyChanges($original, []);
        $changed = $applier->applyChanges($original, ['email' => 'NEW@B.org']);

        self::assertSame([1, 'a@b.org'], [$copied->writes, $copied->email], 'copied as stored');
        self::assertSame([2, 'new@b.org'], [$changed->writes, $changed->email], 'written as an assignment');
        self::assertSame([1, 'a@b.org'], [$original->writes, $original->email]);
    }

    #[Test]
    public function anUninitializedPropertyStaysUninitializedUnlessChanged(): void
    {
        $original = new Newsletter('a@b.org');
        $applier = new ReflectionChangeApplier();
        $topic = new ReflectionProperty(Newsletter::class, 'topic');

        self::assertFalse($topic->isInitialized($applier->applyChanges($original, [])));
        self::assertSame('php', $applier->applyChanges($original, ['topic' => 'php'])->topic);
    }

    #[Test]
    public function anEmptyChangeSetStillYieldsANewEqualInstance(): void
    {
        $signUp = self::signUp();

        $copy = new ReflectionChangeApplier()->applyChanges($signUp, []);

        self::assertNotSame($signUp, $copy);
        self::assertEquals($signUp, $copy);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUnknownPropertyIsAConfigurationFault(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(self::signUp(), ['nickname' => 'w']);
            self::fail('there is no such property');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2520, $fault->getCode());
            self::assertSame('[PI_2520] ' . SignUp::class . ' has no writable property named "nickname".', $fault->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValueOfTheWrongTypeIsAConfigurationFault(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(self::signUp(), ['age' => 'thirty']);
            self::fail('an int property cannot hold a string');
        } catch (ChangeRejectedException $fault) {
            self::assertInstanceOf(Configuration::class, $fault);
            self::assertSame(2522, $fault->getCode());
            self::assertInstanceOf(TypeError::class, $fault->getPrevious());
            self::assertStringNotContainsString('thirty', $fault->getMessage(), 'the rejected value is never shown (E-047)');
        }
    }

    // ── 3.0 specifics ──────────────────────────────────────────────────────

    #[Test]
    public function aPropertyRedeclaredByASubclassIsWrittenOnce(): void
    {
        $original = new RedeclaredTenant(' acme ');
        $applier = new ReflectionChangeApplier();

        $copied = $applier->applyChanges($original, ['label' => 'copy']);
        $changed = $applier->applyChanges($original, ['tenant' => 'acme']);

        self::assertSame([' acme ', 'copy'], [$copied->tenant(), $copied->label], 'one readonly slot, initialized once');
        self::assertSame(['acme', 'main'], [$changed->tenant(), $changed->label]);
        self::assertSame(' acme ', $original->tenant());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStaticPropertyCannotBeChanged(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(new Counter(), ['shared' => 'other']);
            self::fail('static state does not belong to the copy');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2521, $fault->getCode());
        }

        self::assertSame('class state', Counter::$shared);
    }

    #[Test]
    public function aVirtualPropertyIsComputedOnTheCopyNotCopied(): void
    {
        $copy = new ReflectionChangeApplier()->applyChanges(new Profile('Walmir', 'Silva'), ['last' => 'Souza']);

        self::assertSame('Walmir Souza', $copy->fullName);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aVirtualPropertyWithoutASetHookRejectsAChange(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(new Profile('Walmir', 'Silva'), ['fullName' => 'Other']);
            self::fail('a get-only virtual property cannot be written');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2522, $fault->getCode());
            self::assertInstanceOf(\Error::class, $fault->getPrevious());
        }
    }

    #[Test]
    public function anExceptionFromASetHookPropagatesUnchanged(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A name must not be empty.');

        new ReflectionChangeApplier()->applyChanges(new GuardedName('Walmir'), ['name' => '']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEnumCannotBeCopied(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(Suit::Hearts, []);
            self::fail('an enum case cannot be instantiated');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2523, $fault->getCode());
            self::assertInstanceOf(\Error::class, $fault->getPrevious());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anInternalFinalClassCannotBeCopied(): void
    {
        $original = new Randomizer();
        try {
            new ReflectionClass($original)->newInstanceWithoutConstructor();
            self::fail('native allocation of the internal final class must fail');
        } catch (ReflectionException $native) {
            try {
                new ReflectionChangeApplier()->applyChanges($original, []);
                self::fail('an internal final class needs its constructor');
            } catch (ChangeRejectedException $fault) {
                self::assertSame(2523, $fault->getCode());
                self::assertInstanceOf(ReflectionException::class, $fault->getPrevious());
                self::assertSame($native->getMessage(), $fault->getPrevious()->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anInternalNonFinalObjectCannotBeCopied(): void
    {
        $original = new DateTimeImmutable('2026-12-27T00:00:00+00:00');

        $this->assertNotCopyable($original);
        self::assertSame('2026-12-27', $original->format('Y-m-d'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function internalAncestorStateCannotBeCopied(): void
    {
        $original = new class ('2026-12-27T00:00:00+00:00') extends DateTimeImmutable {};

        $this->assertNotCopyable($original);
        self::assertSame('2026-12-27', $original->format('Y-m-d'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anObjectWithDynamicStateCannotBeCopied(): void
    {
        $original = new DynamicProfile('Walmir');
        $original->note = 'synthetic note';

        $this->assertNotCopyable($original);
        self::assertSame('synthetic note', $original->note);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStandardObjectCannotBeCopied(): void
    {
        $original = (object) ['name' => 'Walmir'];

        $this->assertNotCopyable($original);
        self::assertSame('Walmir', $original->name);
    }

    #[Test]
    public function aClassThatPermitsButDoesNotHoldDynamicStateStillCopies(): void
    {
        $original = new DynamicProfile('Walmir');
        $copy = new ReflectionChangeApplier()->applyChanges($original, ['name' => 'Silva']);

        self::assertSame('Silva', $copy->name);
        self::assertSame('Walmir', $original->name);
    }

    #[Test]
    public function aSubclassOfStdClassWithDeclaredStateIsCopied(): void
    {
        $original = new class (' a@b.org ', 30) extends \stdClass {
            public function __construct(public string $email, public int $age) {}
        };

        $copy = new ReflectionChangeApplier()->applyChanges($original, ['email' => 'a@b.org']);

        self::assertSame(['a@b.org', 30], [$copy->email, $copy->age]);
        self::assertSame(' a@b.org ', $original->email);
    }

    #[Test]
    public function aThrowableKeepsItsWholeStateInTheCopy(): void
    {
        $cause = new \RuntimeException('the server closed the connection');
        $original = new class ('order 42 was not saved', 7, $cause, ' acme ') extends \DomainException {
            public function __construct(string $message, int $code, \Throwable $previous, public string $tenant)
            {
                parent::__construct($message, $code, $previous);
            }
        };

        $copy = new ReflectionChangeApplier()->applyChanges($original, ['tenant' => 'acme']);

        self::assertSame('acme', $copy->tenant);
        self::assertSame(['order 42 was not saved', 7, $cause], [$copy->getMessage(), $copy->getCode(), $copy->getPrevious()]);
        self::assertSame([$original->getLine(), $original->getTrace()], [$copy->getLine(), $copy->getTrace()]);
        self::assertSame(' acme ', $original->tenant);
    }

    /** @param \Closure(): object $create */
    #[Test]
    #[DataProvider('subclassesOfInternalClassesWithoutHiddenState')]
    public function aSubclassOfAnInternalClassWithoutHiddenStateIsCopied(\Closure $create): void
    {
        $original = $create();
        $before = (array) $original;

        $copy = new ReflectionChangeApplier()->applyChanges($original, ['label' => 'x']);

        self::assertNotSame($original, $copy);
        self::assertSame(['label' => 'x'] + $before, ['label' => 'x'] + (array) $copy);
        self::assertSame('x', ((array) $copy)['label']);
        self::assertSame($before, (array) $original);
    }

    /** @return iterable<string, array{\Closure(): object}> */
    public static function subclassesOfInternalClassesWithoutHiddenState(): iterable
    {
        $classes = [
            \CURLFile::class => static fn(): object => new class ('/tmp/photo.png', 'image/png', 'photo.png') extends \CURLFile {
                public string $label = ' x ';
            },
            \CURLStringFile::class => static fn(): object => new class ('data', 'note.txt', 'text/plain') extends \CURLStringFile {
                public string $label = ' x ';
            },
            \DOMImplementation::class => static fn(): object => new class extends \DOMImplementation {
                public string $label = ' x ';
            },
            \Dom\Implementation::class => static fn(): object => new class extends \Dom\Implementation {
                public string $label = ' x ';
            },
            \EmptyIterator::class => static fn(): object => new class extends \EmptyIterator {
                public string $label = ' x ';
            },
            \IntlChar::class => static fn(): object => new class extends \IntlChar {
                public string $label = ' x ';
            },
            \LibXMLError::class => static fn(): object => new class extends \LibXMLError {
                public string $label = ' x ';
            },
            \Locale::class => static fn(): object => new class extends \Locale {
                public string $label = ' x ';
            },
            \Normalizer::class => static fn(): object => new class extends \Normalizer {
                public string $label = ' x ';
            },
            \PhpToken::class => static fn(): object => new class (\T_STRING, 'name', 3, 10) extends \PhpToken {
                public string $label = ' x ';
            },
            \Reflection::class => static fn(): object => new class extends \Reflection {
                public string $label = ' x ';
            },
            \SessionHandler::class => static fn(): object => new class extends \SessionHandler {
                public string $label = ' x ';
            },
            \SoapClient::class => static fn(): object => new class (null, ['location' => 'http://localhost/', 'uri' => 'urn:orders']) extends \SoapClient {
                public string $label = ' x ';
            },
            \SoapHeader::class => static fn(): object => new class ('urn:orders', 'tenant', 'acme') extends \SoapHeader {
                public string $label = ' x ';
            },
            \SoapParam::class => static fn(): object => new class ('acme', 'tenant') extends \SoapParam {
                public string $label = ' x ';
            },
            \SoapVar::class => static fn(): object => new class ('acme', 101) extends \SoapVar {
                public string $label = ' x ';
            },
            \php_user_filter::class => static fn(): object => new class extends \php_user_filter {
                public string $label = ' x ';
            },
        ];

        foreach ($classes as $parent => $create) {
            if (class_exists($parent)) {
                yield $parent => [$create];
            }
        }
    }

    #[Test]
    public function aCopiedDomImplementationStillCreatesDocuments(): void
    {
        $copy = new ReflectionChangeApplier()->applyChanges(new \DOMImplementation(), []);

        self::assertSame('order', $copy->createDocument(null, 'order')->documentElement?->nodeName);
    }

    #[Test]
    public function anInternalObjectWithoutHiddenStateIsCopied(): void
    {
        $original = new \CURLFile('/tmp/photo.png', 'image/png', 'photo.png');

        $copy = new ReflectionChangeApplier()->applyChanges($original, ['postname' => 'avatar.png']);

        self::assertSame(['/tmp/photo.png', 'image/png', 'avatar.png'], [$copy->getFilename(), $copy->getMimeType(), $copy->getPostFilename()]);
        self::assertSame('photo.png', $original->getPostFilename());
    }

    #[Test]
    public function aDirectoryIsCopiedWithItsHandle(): void
    {
        $original = dir(__DIR__);
        self::assertInstanceOf(\Directory::class, $original);

        $copy = new ReflectionChangeApplier()->applyChanges($original, []);

        self::assertNotSame($original, $copy);
        self::assertSame([$original->path, $original->handle], [$copy->path, $copy->handle]);
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('subclassesOfInternalClassesWithHiddenState')]
    public function aSubclassOfAnInternalClassWithHiddenStateCannotBeCopied(object $original): void
    {
        $this->assertNotCopyable($original);
    }

    /** @return iterable<string, array{object}> */
    public static function subclassesOfInternalClassesWithHiddenState(): iterable
    {
        yield \ArrayObject::class => [new class ([1, 2]) extends \ArrayObject {}];
        yield \DateInterval::class => [new class ('P1D') extends \DateInterval {}];
        yield \SplFileInfo::class => [new class ('/tmp/photo.png') extends \SplFileInfo {}];
        yield \SplObjectStorage::class => [new class extends \SplObjectStorage {}];
        yield \IteratorIterator::class => [new class (new \EmptyIterator()) extends \IteratorIterator {}];
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDynamicPropertyOnASubclassOfAnAcceptedInternalClassIsRefused(): void
    {
        $original = new #[\AllowDynamicProperties] class ('/tmp/photo.png') extends \CURLFile {};
        $original->{'note'} = 'synthetic note';

        $this->assertNotCopyable($original);
    }

    private function assertNotCopyable(object $original): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges($original, []);
            self::fail('An unsupported object must not return a partial copy.');
        } catch (ChangeRejectedException $fault) {
            self::assertInstanceOf(Configuration::class, $fault);
            self::assertSame(2523, $fault->getCode());
            self::assertInstanceOf(ReflectionException::class, $fault->getPrevious());
            self::assertSame($original::class, $fault->className);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anIntegerKeyNamesNoProperty(): void
    {
        try {
            new ReflectionChangeApplier()->applyChanges(self::signUp(), [0 => 'x']);
            self::fail('a list is not a change set');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2520, $fault->getCode());
            self::assertStringEndsWith('has no writable property with the requested name, which is not a valid identifier.', $fault->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function namesAreResolvedBeforeAnyValueIsWritten(): void
    {
        $original = new GuardedName('Walmir');

        try {
            new ReflectionChangeApplier()->applyChanges($original, ['name' => '', 'missing' => 1]);
            self::fail('an unknown name must stop the change set');
        } catch (ChangeRejectedException $fault) {
            self::assertSame(2520, $fault->getCode(), 'the unknown name wins over the hook that would reject the empty value');
        }
    }

    #[Test]
    public function aParentsPrivatePropertyNamedLikeAChildPropertyIsItsOwnSlot(): void
    {
        $original = new ShadowChild();
        $applier = new ReflectionChangeApplier();

        $public = $applier->applyChanges($original, ['token' => 'new-token']);
        $private = $applier->applyChanges($original, ['code' => 'new-code']);

        self::assertSame(['new-token', 'base-token', 'child-code', 'base-code'], [$public->token, $public->baseToken(), $public->childCode(), $public->baseCode()]);
        self::assertSame(['child-token', 'base-token', 'new-code', 'base-code'], [$private->token, $private->baseToken(), $private->childCode(), $private->baseCode()]);
    }

    #[Test]
    public function anObjectWithAStaticPropertyIsCopiedWithoutTouchingIt(): void
    {
        $copy = new ReflectionChangeApplier()->applyChanges(new Counter(), ['label' => 'copy']);

        self::assertSame('copy', $copy->label);
        self::assertSame('class state', Counter::$shared);
    }

    private static function signUp(): SignUp
    {
        return new SignUp(email: ' A@B.org ', name: ' Walmir ', age: 30);
    }
}
