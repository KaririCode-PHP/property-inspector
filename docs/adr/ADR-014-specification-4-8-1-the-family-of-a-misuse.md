# ADR-014 — Specification 4.8.1: the family of a misuse and the data of a failure

| Field | Value |
|---|---|
| Status | Accepted — 2026-12-17 |
| Component | kariricode/property-inspector 4.1.0 |
| Standards | KaririCode Specification 4.8.1 §8.4, §18, §19.8, §29.2, §32.3; errata E-073 to E-076, E-089, E-091 |
| Related | amends ADR-011 (decision 1, the family); 5.0.0 completes it |

## Context

ADR-011 put every failure of the package in the Runtime family of
kariricode/contract. Specification 4.7.0 (E-075, E-076) gives the family by
who can fix the failure: Runtime is a dependency that failed and a later
call may succeed, and a call that breaks a component's API, or a state the
component forbids, is a defect of the calling code that only a change of
that code fixes, the Configuration family. Every failure here is of the
second kind: a change set that names no writable property, a static
property or a value the property rejects, a class that cannot be copied, an
attribute that cannot be built, or an annotated property left uninitialized.
Retrying any of them gives the same result.

The same section, checked by §29.2 since 4.8.0, gives an exception class one
code and puts what a handler needs in typed properties. The two classes of
ADR-011 carry four and three codes, and their class and property names live
only in the message.

Within 4.x the promise of §32.3 covers the families a caller catches and the
type each method throws.

## Decision

1. **Configuration, with Runtime kept until 5.0.0.** `PropertyInspectionException`
   extends `Configuration` and keeps `Runtime`. Both are markers without
   members, so the change adds a supertype and breaks no implementer.
   `Category::of()` of kariricode/exception reads Configuration first, so
   every edge classifies the failures as a defect of the server, as it did,
   and names the right family; a `catch (Runtime)` still catches them.
   5.0.0 removes Runtime.
2. **Typed data.** `ChangeRejectedException` and `InspectionFailedException`
   carry `public readonly string $className` and `$propertyName`, null for a
   class that cannot be copied. The property name is the one the change set
   gave, so a handler can map it to a field; the message still shows it only
   when it is a plain identifier (E-047).
3. **One code per class in 5.0.0.** Each of the codes 2503, 2506, 2507 and
   2520 to 2523 gets its own class there, keeping its value. Until then
   `ExceptionShapeTest` lists the two classes with their codes, so a third
   class with several codes, or a change to the listed ones, fails.
4. **Conformance of 4.8.1.** `ExceptionShapeTest` checks the shape of §8.4
   and the names of §18 over `src/`, `TestNamesTest` the test names of
   §19.8, and the family rule expects Configuration and the kept Runtime.

## Alternatives Considered

- **Configuration only, in 4.1.0.** Rejected: a `catch (Runtime)` written
  against 3.x and 4.0 would stop catching the failures inside 4.x.
- **Split the classes in 4.1.0.** Rejected: a `catch (ChangeRejectedException)`
  would miss the new classes, which a final class cannot be a parent of.
- **Keep Runtime.** Rejected by E-076: a retry does not fix a defect of the
  calling code, and a circuit breaker that counts Runtime would count it.

## Consequences

### Positive

- Every failure reads as the defect it is, at every edge, without breaking
  a caller.
- A handler reads the class and the property without parsing a message.

### Negative

- Until 5.0.0 the failures implement two families, which the conformance
  tests list.

## ARFA 1.3

- **P4 Protocol Agnosticism:** the family, not the text, decides the answer
  of every edge.

## References

- KaririCode Specification 4.8.1, §8.4, §18, §19.8, §29.2, §32.3; errata
  E-047, E-073 to E-076, E-089, E-091.
- ADR-010 (handler and hook exceptions propagate) and ADR-011 (the exception
  model of 3.0) of this package.
- kariricode/exception, `Category::of()` (SPEC-001 §2.5).
