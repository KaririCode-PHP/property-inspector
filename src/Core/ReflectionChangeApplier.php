<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Core;

use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\PropertyInspector\Exception\ChangeRejectedException;

/**
 * Writes processed values back by copy: returns a new instance of the
 * object's class in which the named properties hold their new values and
 * every other property keeps the original's, leaving the original untouched.
 * It implements `Contract\Inspection\PropertyChangeApplier`, which is how a
 * sanitizer or transformer updates a readonly DPO (ARFA 1.3 P1, ADR-006).
 *
 * Preconditions: $object is an instance of a user-defined class whose state
 * lives in declared properties; each key of $changes names a property the
 * inspector would inspect, and each value fits that property's type. The
 * constructor of the copy does not run, so validate the copy, not the
 * original. An internal class or ancestor that keeps hidden state (such as
 * DateTimeImmutable or ArrayObject) and actual dynamic state are refused
 * before allocating a copy (2523). Throwables and the internal classes of PHP
 * without hidden state (such as stdClass or CURLFile) are accepted; any other
 * internal class is refused. Readonly classes cannot have those shapes.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: allocates the copy and never writes to $object; the copy is
 * a new instance even when $changes is empty. Names are resolved before
 * anything is allocated. Unchanged state is copied as stored, without
 * running set hooks: every storage slot is written exactly once, the private
 * properties of parent classes included and a property redeclared by a
 * subclass only once. Changed properties are assigned, so their set hooks
 * run; an \Exception thrown by a hook propagates unchanged (ADR-010). An
 * uninitialized property stays uninitialized unless $changes sets it, except
 * that a property with a default value that was unset() gets its default back.
 * Failures raise ChangeRejectedException (2520 unknown name, 2521 static
 * property, 2522 rejected value, 2523 class that cannot be copied) instead of
 * returning a partial copy.
 *
 * Example:
 *
 * ```php
 * use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
 *
 * final readonly class SignUp
 * {
 *     public function __construct(public string $email) {}
 * }
 *
 * $signUp = new SignUp(' walmir@kariricode.org ');
 * $clean = (new ReflectionChangeApplier())->applyChanges($signUp, ['email' => trim($signUp->email)]);
 *
 * assert($clean->email === 'walmir@kariricode.org');
 * assert($signUp->email === ' walmir@kariricode.org ');
 * ```
 *
 * References: SPEC-001; ADR-006; ADR-010; ARFA 1.3 P1.
 *
 * @see \KaririCode\Contract\Inspection\PropertyChangeApplier
 * @see https://wiki.php.net/rfc/readonly_properties_v2
 *
 * @since 3.0.0
 *
 * @api
 */
final readonly class ReflectionChangeApplier implements PropertyChangeApplier
{
    /**
     * The non-final internal classes of PHP and its bundled extensions whose
     * instances keep no state outside declared properties, so that copying the
     * storage slots copies everything. PHP cannot tell this at run time: an
     * internal class that is not listed is refused. Throwables need no entry.
     * The names are plain strings because an extension may not be loaded.
     */
    private const array INTERNAL_CLASSES_WITHOUT_HIDDEN_STATE = [
        'stdClass',
        'CURLFile',
        'CURLStringFile',
        'Directory',
        'DOMImplementation',
        'Dom\Implementation',
        'EmptyIterator',
        'IntlChar',
        'LibXMLError',
        'Locale',
        'Normalizer',
        'PhpToken',
        'Reflection',
        'SessionHandler',
        'SoapClient',
        'SoapHeader',
        'SoapParam',
        'SoapVar',
        'php_user_filter',
    ];

    #[\Override]
    public function applyChanges(object $object, array $changes): object
    {
        $class = new \ReflectionClass($object);
        if (! $class->isReadOnly() && ! ($class->isInternal() && $class->isFinal())) {
            $this->requireDeclaredState($class, $object);
        }

        $targets = $this->targets($class, $changes);
        $copy = $this->blank($class);

        $this->copyStoredState(class: $class, source: $object, copy: $copy, targets: $targets);

        foreach ($targets as $name => $property) {
            try {
                $property->setValue($copy, $changes[$name]);
            } catch (\Error $cause) {
                throw ChangeRejectedException::valueRejected(className: $class->getName(), propertyName: $name, cause: $cause);
            }
        }

        return $copy;
    }

    /**
     * Readonly classes cannot have dynamic properties or an internal ancestor.
     * Native allocation refuses the internal final classes that have their own allocator, preserving its cause.
     * For other classes, refuse state that the declared storage-slot copy cannot preserve.
     * A Throwable and the listed internal classes keep all of their state in declared
     * properties: the copy is complete for them.
     *
     * @param \ReflectionClass<object> $class
     */
    private function requireDeclaredState(\ReflectionClass $class, object $object): void
    {
        for ($declaring = $class; false !== $declaring; $declaring = $declaring->getParentClass()) {
            if ($declaring->isInternal() && ! $object instanceof \Throwable && $this->mayHideState($declaring->getName())) {
                throw ChangeRejectedException::notCopyable($class->getName(), new \ReflectionException('The class has internal storage.'));
            }
        }

        foreach (new \ReflectionObject($object)->getProperties() as $property) {
            if (! $property->isDefault()) {
                throw ChangeRejectedException::notCopyable($class->getName(), new \ReflectionException('The object has dynamic storage.'));
            }
        }
    }

    private function mayHideState(string $internalClass): bool
    {
        return ! \in_array($internalClass, self::INTERNAL_CLASSES_WITHOUT_HIDDEN_STATE, strict: true);
    }

    /**
     * @param \ReflectionClass<object> $class
     * @param array<string, mixed>     $changes
     *
     * @return array<string, \ReflectionProperty>
     */
    private function targets(\ReflectionClass $class, array $changes): array
    {
        $targets = [];

        foreach (array_keys($changes) as $name) {
            $targets[$name] = $this->target($class, $name);
        }

        return $targets;
    }

    /**
     * @param \ReflectionClass<object> $class
     */
    private function target(\ReflectionClass $class, int|string $name): \ReflectionProperty
    {
        $propertyName = \is_int($name) ? (string) $name : $name;

        try {
            $property = $class->getProperty($propertyName);
        } catch (\ReflectionException $cause) {
            throw ChangeRejectedException::unknownProperty(className: $class->getName(), propertyName: $propertyName, cause: $cause);
        }

        if ($property->isStatic()) {
            throw ChangeRejectedException::staticProperty($class->getName(), $propertyName);
        }

        return $property;
    }

    /**
     * @template T of object
     *
     * @param \ReflectionClass<T> $class
     *
     * @return T
     */
    private function blank(\ReflectionClass $class): object
    {
        try {
            return $class->newInstanceWithoutConstructor();
        } catch (\ReflectionException|\Error $cause) {
            throw ChangeRejectedException::notCopyable($class->getName(), $cause);
        }
    }

    /**
     * @param \ReflectionClass<object>          $class
     * @param array<string, \ReflectionProperty> $targets
     */
    private function copyStoredState(\ReflectionClass $class, object $source, object $copy, array $targets): void
    {
        foreach ($this->storageSlots($class) as $property) {
            if ($this->isTarget($property, $targets)) {
                continue;
            }
            if (! $property->isInitialized($source)) {
                if ($property->isInitialized($copy)) {
                    $this->clearDefault($property, $copy);
                }
            } else {
                $property->setRawValue($copy, $property->getRawValue($source));
            }
        }
    }

    private function clearDefault(\ReflectionProperty $property, object $copy): void
    {
        $scope = $property->getDeclaringClass();
        if ($scope->isInternal()) {
            throw ChangeRejectedException::notCopyable($copy::class, new \ReflectionException('Cannot unset internal storage.'));
        }
        $clear = \Closure::bind(closure: static function (object $target, string $name): void {
            unset($target->{$name});
        }, newThis: null, newScope: $scope->getName());
        if ($clear === null) {
            throw ChangeRejectedException::notCopyable($copy::class, new \ReflectionException('Cannot access property scope.'));
        }
        $clear($copy, $property->getName());
    }

    /**
     * Every storage slot of the class hierarchy, once. The walk is needed
     * because a child's getProperties() omits its parents' private
     * properties. A private property is a slot of its declaring class and is
     * met only at that class's level. A public or protected name is one slot
     * however many classes declare it, so only its most derived declaration
     * is kept.
     *
     * @param \ReflectionClass<object> $class
     *
     * @return list<\ReflectionProperty>
     */
    private function storageSlots(\ReflectionClass $class): array
    {
        $slots = [];
        $shared = [];

        for ($declaring = $class; false !== $declaring; $declaring = $declaring->getParentClass()) {
            foreach ($declaring->getProperties() as $property) {
                if (! $this->isDeclaredStorage($property, $declaring)) {
                    continue;
                }

                if ($property->isPrivate()) {
                    $slots[] = $property;

                    continue;
                }

                if (! isset($shared[$property->getName()])) {
                    $slots[] = $property;
                    $shared[$property->getName()] = $property;
                }
            }
        }

        return $slots;
    }

    /**
     * @param \ReflectionClass<object> $declaring
     */
    private function isDeclaredStorage(\ReflectionProperty $property, \ReflectionClass $declaring): bool
    {
        return $property->getDeclaringClass()->getName() === $declaring->getName()
            && ! $property->isStatic()
            && ! $property->isVirtual();
    }

    /**
     * A change targets the slot of the property the object's class sees under
     * that name. getProperty() returns the most derived declaration, the same
     * one storageSlots() keeps for a shared name, and a class cannot declare
     * two properties with one name, so the declaring class identifies the
     * slot. A parent's private property with the same name is another slot.
     *
     * @param array<string, \ReflectionProperty> $targets
     */
    private function isTarget(\ReflectionProperty $property, array $targets): bool
    {
        $target = $targets[$property->getName()] ?? null;

        return null !== $target && $target->getDeclaringClass()->getName() === $property->getDeclaringClass()->getName();
    }
}
