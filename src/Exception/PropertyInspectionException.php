<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;

/**
 * Marks every failure this package raises itself, so a caller can catch the
 * package's own faults in one place, their family, or the ecosystem root
 * (`Contract\Exception\ExceptionInterface`). Each failure carries a stable
 * code in the range PI-2500–2599 and a message that starts with
 * `[PI_<code>]`.
 *
 * Every failure here is a defect of the calling code or of the declarations
 * it inspects, which only a change of that code fixes: the Configuration
 * family (Specification 4.8.0 §8.4, E-076), which `Category::of()` of
 * kariricode/exception reads first. The Runtime family stays a supertype
 * until 5.0.0 for the callers that catch it (ADR-014).
 *
 * | Code | Raised by                    | Cause                                          |
 * |------|------------------------------|------------------------------------------------|
 * | 2503 | InspectionFailedException    | an attribute cannot be instantiated (\Error)    |
 * | 2506 | InspectionFailedException    | an attribute constructor threw an \Exception   |
 * | 2507 | InspectionFailedException    | an annotated property is not initialized       |
 * | 2520 | ChangeRejectedException      | no writable property has that name             |
 * | 2521 | ChangeRejectedException      | the named property is static                   |
 * | 2522 | ChangeRejectedException      | the property rejects the value (\Error)        |
 * | 2523 | ChangeRejectedException      | the object's class cannot be copied            |
 *
 * Exceptions thrown by a handler, or by the object's own property hooks, are
 * not wrapped: they reach the caller unchanged and keep their family
 * (ADR-010).
 *
 * Preconditions: catch it, do not implement it; only the exceptions of this
 * package carry it.
 *
 * Thread-safety: an exception is immutable once created.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
 * use KaririCode\PropertyInspector\Exception\PropertyInspectionException;
 *
 * final readonly class SignUp
 * {
 *     public function __construct(public string $email) {}
 * }
 *
 * $code = null;
 *
 * try {
 *     (new ReflectionChangeApplier())->applyChanges(new SignUp('a@b.c'), ['nickname' => 'Wal']);
 * } catch (PropertyInspectionException $fault) {
 *     $code = $fault->getCode();
 * }
 *
 * assert($code === 2520);
 * ```
 *
 * References: ADR-010; ADR-011; ADR-014.
 *
 * @see https://github.com/KaririCode-PHP/property-inspector/blob/main/docs/adr/ADR-011-exception-model-3-0.md
 * @see \KaririCode\Contract\Exception\Configuration
 *
 * @since 3.0.0
 *
 * @api
 */
interface PropertyInspectionException extends Configuration, Runtime {}
