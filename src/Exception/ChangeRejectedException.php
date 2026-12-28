<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Exception;

/**
 * Signals that a change set cannot be written to a copy of the object: a key
 * names no writable property, names a static property, carries a value the
 * property rejects, or the object's class cannot be copied at all. It is
 * raised instead of returning a partial copy.
 *
 * Preconditions: built only through the named factories; the cause is kept
 * as previous and never copied into the message, and the rejected value is
 * never shown (Spec V4.3.3 E-047). A property name comes from the caller's
 * change set, so it appears in the message only when it is a plain ASCII
 * identifier; anything else is reported as an invalid name. A handler reads
 * the class and the property from `$className` and `$propertyName`, never
 * from the message (Specification 4.8.0 §8.4).
 *
 * Thread-safety: immutable once created.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\PropertyInspector\Exception\ChangeRejectedException;
 *
 * $fault = ChangeRejectedException::unknownProperty('SignUp', 'nickname');
 *
 * assert($fault->getCode() === 2520 && $fault->propertyName === 'nickname');
 * assert($fault->getMessage() === '[PI_2520] SignUp has no writable property named "nickname".');
 * ```
 *
 * References: ADR-011; ADR-014; Specification errata E-047.
 *
 * @see PropertyInspectionException
 * @see https://github.com/KaririCode-PHP/property-inspector/blob/main/docs/adr/ADR-011-exception-model-3-0.md
 *
 * @since 3.0.0
 *
 * @api
 */
final class ChangeRejectedException extends \RuntimeException implements PropertyInspectionException
{
    private const int CODE_UNKNOWN_PROPERTY = 2520;
    private const int CODE_STATIC_PROPERTY = 2521;
    private const int CODE_VALUE_REJECTED = 2522;
    private const int CODE_NOT_COPYABLE = 2523;
    private const string IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';

    /**
     * @param string      $className    the class of the object the change set was meant for
     * @param string|null $propertyName the property the change set named, as given; null when the class itself cannot be copied
     */
    private function __construct(
        int $code,
        public readonly string $className,
        public readonly ?string $propertyName = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(message: \sprintf('[PI_%d] %s', $code, self::rule(code: $code, className: $className, propertyName: $propertyName)), code: $code, previous: $previous);
    }

    /**
     * Also raised for a private property of a parent class, which is not
     * visible through the object's class.
     */
    public static function unknownProperty(string $className, string $propertyName, ?\ReflectionException $cause = null): self
    {
        return new self(code: self::CODE_UNKNOWN_PROPERTY, className: $className, propertyName: $propertyName, previous: $cause);
    }

    public static function staticProperty(string $className, string $propertyName): self
    {
        return new self(code: self::CODE_STATIC_PROPERTY, className: $className, propertyName: $propertyName);
    }

    /**
     * The property's type, a readonly or read-only constraint, or a set hook
     * raised an \Error while the value was assigned.
     */
    public static function valueRejected(string $className, string $propertyName, \Error $cause): self
    {
        return new self(code: self::CODE_VALUE_REJECTED, className: $className, propertyName: $propertyName, previous: $cause);
    }

    /**
     * Enums and internal final classes cannot be instantiated without their
     * constructor, and state outside declared properties (hidden in an internal
     * class, or dynamic) would be missing in the copy.
     */
    public static function notCopyable(string $className, \Throwable $cause): self
    {
        return new self(code: self::CODE_NOT_COPYABLE, className: $className, previous: $cause);
    }

    /** The rule each code states; a property name from the change set shows only as a plain identifier. */
    private static function rule(int $code, string $className, ?string $propertyName): string
    {
        return match ($code) {
            self::CODE_UNKNOWN_PROPERTY => \sprintf('%s has no writable property %s.', $className, self::describe($propertyName ?? '')),
            self::CODE_STATIC_PROPERTY => \sprintf('%s::$%s is static and is not part of an instance.', $className, $propertyName ?? ''),
            self::CODE_VALUE_REJECTED => \sprintf('%s::$%s rejects the new value.', $className, $propertyName ?? ''),
            default => \sprintf('Instances of %s cannot be copied: they need their constructor or hold state outside declared properties.', $className),
        };
    }

    private static function describe(string $propertyName): string
    {
        return 1 === preg_match(self::IDENTIFIER, $propertyName)
            ? 'named "' . $propertyName . '"'
            : 'with the requested name, which is not a valid identifier';
    }
}
