# ADR-016 — A service provider that the application lists

| Field | Value |
|---|---|
| Status | Proposed — 2027-01-02 |
| Component | kariricode/property-inspector 4.2.0 |
| Standards | KaririCode Specification 4.11.0 §31, §32.3 |
| Related | ADR-009 (the two contracts) |

## Context

kariricode/sanitizer, validator, transformer, serializer and mapper take a
`PropertyInspector`, and most of them a `PropertyChangeApplier`, from the
container. Their providers do not bind the two contracts, because they only
suggest this package. So every application wrote the same two bindings, with
four imports, before any of them worked, and one that forgot them learned it
from the container when the first request was sanitized.

kariricode/framework discovers the providers that packages declare under
`extra.kariricode.providers` of their `composer.json`, and boots them before
those of the application. In kariricode/dependency-injection, `bind()` refuses
an id that is already bound.

## Decision

- `Provider\PropertyInspectorServiceProvider` binds each of the two contracts,
  shared, unless the container has it already.
- The application lists the provider. `composer.json` does not declare it for
  discovery: where a provider of the application binds the contracts with
  `bind()`, the discovered one would run first and the boot would stop. That
  is a break of compatibility, so the declaration waits for 5.0.0.

## Alternatives Considered

- **Declare it for discovery now.** Rejected for 4.x, for the reason above.
- **Bind with `instance()`.** Rejected: an instance wins over a later
  `bind()`, so the application's own implementation would be ignored without
  a word.
- **Let the sanitizer and the others fall back on this package.** Rejected:
  they depend on the contract only (§31), and would have to look a class of
  another package up by name.

## Consequences

### Positive

- One line, and one import, connects every processor of the ecosystem.
- An application that binds its own implementation first keeps it.

### Negative

- The line is still the application's to write until 5.0.0.

## ARFA 1.3

- **P4 Protocol Agnosticism:** the processors keep asking for the contract;
  the application chooses who answers.

## References

- KaririCode Specification 4.11.0, §31, §32.3.
- kariricode/framework, README, *Package discovery* (`PackageManifest`).
- kariricode/dependency-injection `Container::bind()` (3100).
