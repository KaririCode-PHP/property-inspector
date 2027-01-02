<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Tests\Conformance;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\PropertyInspector\Exception\PropertyInspectionException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Executable form of the KaririCode Specification 4.8.1 / ARFA 1.3 rules that
 * apply to this component (§4, §8.4, §17, §18, §24, §29, §31, §32);
 * ExceptionShapeTest holds the shape of §8.4 and the names of §18, and
 * TestNamesTest the test names of §19.8.
 *
 * The deviations kept are listed in constants and justified in ADR-008 and
 * ADR-014. Every list is exact: a new violation fails, and so does a fixed
 * one, until the list is updated together with the ADR.
 */
#[CoversNothing]
final class SpecConformanceTest extends TestCase
{
    /** §18: no parameterless getters (the 2.x ones left with ADR-009). */
    private const array GETTER_DEVIATIONS = [];

    /** §18: no arrays as domain return values (ADR-009). */
    private const array ARRAY_RETURN_DEVIATIONS = [];

    /** `object` parameters, accepted permanently: the domain is any object (ADR-008). */
    private const array OBJECT_PARAMETER_DEVIATIONS = [
        'Core\\ReflectionChangeApplier::applyChanges($object)',
        'Core\\ReflectionPropertyInspector::inspect($object)',
    ];

    /** Every concrete class is final (ADR-009). */
    private const array NON_FINAL_DEVIATIONS = [];

    /** The six exception families of kariricode/contract 2.11 (Spec V4.3.3 §8.4). */
    private const array CONTRACT_FAMILIES = [
        'KaririCode\\Contract\\Exception\\Configuration',
        'KaririCode\\Contract\\Exception\\ContainerFailure',
        'KaririCode\\Contract\\Exception\\NotFound',
        'KaririCode\\Contract\\Exception\\Protocol',
        'KaririCode\\Contract\\Exception\\Runtime',
        'KaririCode\\Contract\\Exception\\Validation',
    ];

    private const array FORBIDDEN_METHODS = ['toArray', 'fromArray', 'jsonSerialize', '__get', '__set', '__isset', '__unset', '__call', '__callStatic'];

    // ── §29.2 structure ─────────────────────────────────────────────

    #[Test]
    public function everySourceFileIsStrictAndDeclaresOneTypeMatchingItsPath(): void
    {
        $violations = [];
        foreach (SourceTree::sourceFiles() as $relative => $path) {
            $code = SourceTree::read($path);
            $expected = SourceTree::NAMESPACE_ROOT . str_replace(['/', '.php'], ['\\', ''], $relative);
            $declared = self::typesDeclaredIn($code);
            if (! str_contains($code, 'declare(strict_types=1);') || [$expected] !== $declared) {
                $violations[] = $relative . ' declares [' . implode(', ', $declared) . ']';
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function namesCarryNoInterfaceSuffixNorVagueNoun(): void
    {
        $violations = array_values(array_filter(
            SourceTree::declaredTypes(),
            static fn(string $type): bool => 1 === preg_match('/(Interface|Manager|Helper|Util|Utils|Utility)$/', SourceTree::shortName($type)),
        ));

        self::assertSame([], $violations);
    }

    #[Test]
    public function noSerializationOrMagicMethodsAndShallowInheritance(): void
    {
        $violations = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $reflection = new \ReflectionClass($type);
            foreach ($reflection->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() === $type && \in_array($method->getName(), self::FORBIDDEN_METHODS, true)) {
                    $violations[] = $type . '::' . $method->getName();
                }
            }
            $depth = 0;
            for ($parent = $reflection->getParentClass(); false !== $parent; $parent = $parent->getParentClass()) {
                ++$depth;
            }
            if ($depth > 2) {
                $violations[] = $type . ' inheritance depth ' . $depth;
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function constantsAreTypedAndOverridesAreMarked(): void
    {
        $violations = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $reflection = new \ReflectionClass($type);
            foreach ($reflection->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() === $type && ! $constant->hasType()) {
                    $violations[] = $type . '::' . $constant->getName() . ' is untyped';
                }
            }
            if ($reflection->isInterface()) {
                continue;
            }
            foreach ($reflection->getMethods() as $method) {
                if ($method->getDeclaringClass()->getName() !== $type) {
                    continue;
                }
                foreach ($reflection->getInterfaces() as $interface) {
                    if ($interface->hasMethod($method->getName()) && [] === $method->getAttributes(\Override::class)) {
                        $violations[] = $type . '::' . $method->getName() . ' lacks #[\\Override]';
                    }
                }
            }
        }

        self::assertSame([], $violations);
    }

    #[Test]
    public function concreteClassesAreFinalExceptListedDeviations(): void
    {
        $nonFinal = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $reflection = new \ReflectionClass($type);
            if (! $reflection->isInterface() && ! $reflection->isAbstract() && ! $reflection->isFinal()) {
                $nonFinal[] = substr($type, \strlen(SourceTree::NAMESPACE_ROOT));
            }
        }

        self::assertSame(self::NON_FINAL_DEVIATIONS, $nonFinal);
    }

    // ── §18 antipatterns (exact deviation lists) ────────────────────

    #[Test]
    public function gettersArrayReturnsAndObjectParametersMatchTheDeviationLists(): void
    {
        $getters = $arrays = $objects = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $short = substr($type, \strlen(SourceTree::NAMESPACE_ROOT));
            foreach (new \ReflectionClass($type)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $type) {
                    continue;
                }
                $name = $short . '::' . $method->getName();
                if (1 === preg_match('/^get[A-Z]/', $method->getName()) && 0 === $method->getNumberOfParameters()) {
                    $getters[] = $name;
                }
                if ('array' === (string) $method->getReturnType()) {
                    $arrays[] = $name;
                }
                foreach ($method->getParameters() as $parameter) {
                    if ('object' === (string) $parameter->getType()) {
                        $objects[] = $name . '($' . $parameter->getName() . ')';
                    }
                }
            }
        }
        sort($getters);
        sort($arrays);
        sort($objects);

        self::assertSame(self::GETTER_DEVIATIONS, $getters, 'parameterless getters (§18)');
        self::assertSame(self::ARRAY_RETURN_DEVIATIONS, $arrays, 'arrays as domain return types (§18)');
        self::assertSame(self::OBJECT_PARAMETER_DEVIATIONS, $objects, 'object parameters (ADR-008)');
    }

    #[Test]
    public function everyCatchFailsClosed(): void
    {
        $violations = [];
        foreach (SourceTree::sourceFiles() as $relative => $path) {
            $tokens = \PhpToken::tokenize(SourceTree::read($path));
            foreach ($tokens as $index => $token) {
                if ($token->is(\T_CATCH) && ! self::blockAfterContainsThrow($tokens, $index)) {
                    $violations[] = $relative . ':' . $token->line;
                }
            }
        }

        self::assertSame([], $violations, 'a catch that does not re-throw fails open (§18)');
    }

    // ── §17 documentation ───────────────────────────────────────────

    #[Test]
    public function typeDocumentationMeetsTheCriteria(): void
    {
        $violations = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $reflection = new \ReflectionClass($type);
            $doc = (string) $reflection->getDocComment();
            $summary = trim((string) preg_replace('#^/\*\*\s*\*?\s*#', '', $doc));
            $required = ['@since' => '@since', 'thread-safety' => 'Thread-safety', 'reference' => '@see'];
            if (! $reflection->isInterface()) {
                $required += ['example (C4)' => 'Example:', 'side effects (C3)' => 'ide effects'];
            }
            if ('' === $doc || 1 === preg_match('/^(Represents|Class|Interface)\b/i', $summary)) {
                $violations[] = $type . ': missing or tautological domain role (C1)';
            }
            foreach ($required as $label => $needle) {
                if (! str_contains($doc, $needle)) {
                    $violations[] = $type . ': missing ' . $label;
                }
            }
        }

        self::assertSame([], $violations);
    }

    // ── §8.4 errors ─────────────────────────────────────────────────

    #[Test]
    public function errorCodesAreUniqueInsideTheDeclaredRangeAndDocumented(): void
    {
        $range = (string) (self::composer()['extra']['kariricode']['error-code-range'] ?? '');
        self::assertSame(1, preg_match('/^PI-(\d{4})\x{2013}(\d{4})$/u', $range, $bounds), 'error-code-range');

        $codes = [];
        foreach (self::exceptionClasses() as $class) {
            foreach ($class->getReflectionConstants() as $constant) {
                if (str_starts_with($constant->getName(), 'CODE_')) {
                    $codes[] = (int) $constant->getValue();
                }
            }
        }
        sort($codes);

        self::assertSame($codes, array_values(array_unique($codes)));
        self::assertGreaterThanOrEqual((int) $bounds[1], $codes[0]);
        self::assertLessThanOrEqual((int) $bounds[2], $codes[\count($codes) - 1]);

        preg_match_all('/^\|\s*(25\d\d)\s*\|/m', SourceTree::read(SourceTree::root() . '/docs/spec/SPEC-001-property-inspection-pipeline.md'), $documented);
        self::assertSame($codes, array_map('intval', $documented[1]), 'SPEC-001 error table');
    }

    #[Test]
    public function everyExceptionIsFinalAndInTheConfigurationFamily(): void
    {
        $classes = self::exceptionClasses();
        self::assertNotEmpty($classes);

        foreach ($classes as $class) {
            $families = array_values(array_intersect(self::CONTRACT_FAMILIES, $class->getInterfaceNames()));

            // E-076: a misuse is Configuration, which Category::of() reads first;
            // Runtime stays a supertype until 5.0.0 for the callers that catch it (ADR-014).
            self::assertSame(['KaririCode\\Contract\\Exception\\Configuration', 'KaririCode\\Contract\\Exception\\Runtime'], $families, $class->getName());
            self::assertTrue($class->implementsInterface(PropertyInspectionException::class), $class->getName());
            self::assertTrue($class->implementsInterface(ExceptionInterface::class), $class->getName());
            self::assertTrue($class->isFinal(), $class->getName());
            self::assertFalse($class->getConstructor()?->isPublic() ?? true, $class->getName() . ' is built through named factories only');
        }
    }

    // ── §4 / §31 / §32 metadata, tooling, supply chain ──────────────

    #[Test]
    public function composerDeclaresG4MetadataAndTheSpecToolchain(): void
    {
        $composer = self::composer();

        self::assertSame(
            ['arfa' => ['version' => '1.3', 'level' => 1], 'asvs' => ['version' => '5.0', 'level' => 1], 'spec' => '4.11.0', 'error-code-range' => "PI-2500\u{2013}2599"],
            $composer['extra']['kariricode'] ?? null,
            'Spec V4.3.3 §4, gate G4',
        );
        // The contract is the only runtime dependency (§31, ADR-009).
        self::assertSame(['php', 'kariricode/contract'], array_keys((array) ($composer['require'] ?? [])));
        self::assertSame('^3.0', $composer['require']['kariricode/contract'] ?? null, 'Contract 3 only; the Inspection contracts came with 2.12.0');
        // kcode installs the toolchain and runs the root configs (ADR-013): no
        // require-dev, and every tool pinned to an exact version in devkit.php.
        self::assertArrayNotHasKey('require-dev', $composer);
        $devkit = require SourceTree::root() . '/devkit.php';
        self::assertIsArray($devkit);
        self::assertTrue($devkit['root_configs'] ?? null, 'the Specification configs, not the generated ones');
        $tools = (array) ($devkit['tools'] ?? []);
        foreach (['phpunit', 'phpstan', 'psalm', 'php-cs-fixer', 'infection/infection'] as $tool) {
            self::assertArrayHasKey($tool, $tools);
            self::assertMatchesRegularExpression('/\A\d+\.\d+\.\d+\z/', (string) $tools[$tool], "{$tool} is pinned exactly (§32)");
        }

        foreach (['phpunit.xml.dist', 'phpstan.neon', 'psalm.xml', '.php-cs-fixer.dist.php', 'infection.json5', 'composer.lock', 'devkit.php', 'tools/complexity-baseline.json'] as $file) {
            self::assertFileExists(SourceTree::root() . '/' . $file);
        }
    }

    #[Test]
    public function lockIsVersionedButNotDistributedAndWorkflowsArePinned(): void
    {
        $root = SourceTree::root();
        self::assertStringNotContainsString('composer.lock', SourceTree::read($root . '/.gitignore'));
        self::assertMatchesRegularExpression('#^/composer\.lock\s+export-ignore$#m', SourceTree::read($root . '/.gitattributes'));

        $workflows = glob($root . '/.github/workflows/*.yml') ?: [];
        self::assertNotEmpty($workflows);
        foreach ($workflows as $workflow) {
            preg_match_all('/uses:\s*([^\s#]+)/', SourceTree::read($workflow), $uses);
            foreach ($uses[1] as $action) {
                self::assertMatchesRegularExpression('/@[0-9a-f]{40}$/', $action, basename($workflow) . ': ' . $action);
            }
        }
    }

    #[Test]
    public function theTreeHasNoScaffoldingArtifacts(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(SourceTree::root(), \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        $artifacts = [];
        foreach ($iterator as $entry) {
            if ($entry instanceof \SplFileInfo && 1 !== preg_match('#/(vendor|\.git|build)/#', $entry->getPathname()) && str_contains($entry->getFilename(), '{')) {
                $artifacts[] = $entry->getPathname();
            }
        }

        self::assertSame([], $artifacts, 'brace-expansion leftovers');
    }

    // ── documentation layout and references ─────────────────────────

    #[Test]
    public function theDocumentationKeepsItsLayoutAndTheAdrFormat(): void
    {
        $root = SourceTree::root();
        foreach (['README.md', 'CHANGELOG.md', 'SECURITY.md', 'CONTRIBUTING.md', 'UPGRADE-3.0.md', 'docs/README.md', 'docs/spec/SPEC-001-property-inspection-pipeline.md', 'docs/quality/QD-V433-COMPLIANCE.md', 'docs/security/THREAT-MODEL.md'] as $file) {
            self::assertFileExists($root . '/' . $file);
        }

        $adrs = glob($root . '/docs/adr/ADR-*.md') ?: [];
        self::assertNotEmpty($adrs);
        foreach ($adrs as $adr) {
            $content = SourceTree::read($adr);
            foreach (['| Status |', '## Context', '## Decision', '## Alternatives Considered', '## Consequences', '## ARFA 1.3', '## References'] as $section) {
                self::assertStringContainsString($section, $content, basename($adr));
            }
        }
    }

    #[Test]
    public function everyAdrAndSpecReferenceResolves(): void
    {
        $root = SourceTree::root();
        $known = [];
        foreach (array_merge(glob($root . '/docs/adr/*.md') ?: [], glob($root . '/docs/spec/*.md') ?: []) as $document) {
            if (1 === preg_match('/^((?:ADR|SPEC)-\d{3})/', basename($document), $id)) {
                $known[$id[1]] = true;
            }
        }

        $missing = [];
        foreach (array_merge(array_values(SourceTree::sourceFiles()), SourceTree::documentationFiles()) as $file) {
            preg_match_all('/\b((?:ADR|SPEC)-\d{3})\b/', SourceTree::read($file), $references);
            foreach (array_unique($references[1]) as $reference) {
                if (! isset($known[$reference])) {
                    $missing[] = $reference . ' in ' . substr($file, \strlen($root) + 1);
                }
            }
        }

        self::assertSame([], $missing);
    }

    // ── helpers ─────────────────────────────────────────────────────

    /** @return list<\ReflectionClass<object>> */
    private static function exceptionClasses(): array
    {
        $classes = [];
        foreach (SourceTree::declaredTypes() as $type) {
            $class = new \ReflectionClass($type);
            if (! $class->isInterface() && $class->implementsInterface(\Throwable::class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /** @return array<string, mixed> */
    private static function composer(): array
    {
        $composer = json_decode(SourceTree::read(SourceTree::root() . '/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);

        /** @var array<string, mixed> $composer */
        return $composer;
    }

    /** @return list<string> */
    private static function typesDeclaredIn(string $code): array
    {
        $tokens = \PhpToken::tokenize($code);
        $namespace = '';
        $types = [];
        foreach ($tokens as $index => $token) {
            if ($token->is(\T_NAMESPACE)) {
                $namespace = self::nextName($tokens, $index);
            }
            // `Foo::class`, `new class` and a named argument such as `class: $class` declare nothing
            if ($token->is([\T_CLASS, \T_INTERFACE, \T_TRAIT, \T_ENUM]) && ! self::previousIs($tokens, $index, [\T_DOUBLE_COLON, \T_NEW]) && ($tokens[$index + 1] ?? null)?->text !== ':') {
                $types[] = $namespace . '\\' . self::nextName($tokens, $index);
            }
        }

        return $types;
    }

    /** @param list<\PhpToken> $tokens */
    private static function nextName(array $tokens, int $index): string
    {
        for ($i = $index + 1, $count = \count($tokens); $i < $count; ++$i) {
            if ($tokens[$i]->is([\T_STRING, \T_NAME_QUALIFIED])) {
                return $tokens[$i]->text;
            }
        }

        return '';
    }

    /**
     * @param list<\PhpToken> $tokens
     * @param list<int>       $kinds
     */
    private static function previousIs(array $tokens, int $index, array $kinds): bool
    {
        for ($i = $index - 1; $i >= 0; --$i) {
            if (! $tokens[$i]->isIgnorable()) {
                return $tokens[$i]->is($kinds);
            }
        }

        return false;
    }

    /** @param list<\PhpToken> $tokens */
    private static function blockAfterContainsThrow(array $tokens, int $index): bool
    {
        $depth = 0;
        for ($i = $index + 1, $count = \count($tokens); $i < $count; ++$i) {
            if ('{' === $tokens[$i]->text) {
                ++$depth;
            } elseif ('}' === $tokens[$i]->text && 0 === --$depth) {
                return false;
            } elseif ($depth > 0 && $tokens[$i]->is(\T_THROW)) {
                return true;
            }
        }

        return false;
    }
}
