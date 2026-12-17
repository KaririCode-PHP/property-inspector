# ADR-015 — Instruction lanes for the request path

| Field | Value |
|---|---|
| Status | Accepted — 2026-12-17 |
| Component | kariricode/property-inspector 4.1.1 |
| Standards | KaririCode Specification 4.8.1 §13.4, §29.1; errata E-078, E-094 |
| Related | ADR-014 (the 4.1.0 that should have added them) |

## Context

Specification 4.8.0 asks a component on the request path, whose code an
application runs for every request it serves, to keep the speed of its hot
operations with instruction lanes, by its next minor release (E-078).
kariricode/validator reads the `#[Validate]` attributes of a request's object
through `inspect()`, and kariricode/sanitizer and kariricode/transformer write
its processed values to a copy through `applyChanges()`: this package is on
the request path. 4.1.0, its next minor release, declared no lane, and its
quality record called the check not required.

## Decision

`devkit.php` declares two benchmarks, counted with OPcache with and without
the JIT and gated by `composer perf-cachegrind` against the baseline in
`tools/quality/devkit-instructions.json`, with a tolerance of 1%:

- `property-inspect` inspects 1,000 objects of a class with six properties,
  four with an attribute, after the warmup pass has analyzed the class.
- `property-apply` applies two changes to 1,000 readonly objects of six
  properties.

Each workload reads what it builds (E-094): the handler sums the values it
receives, and the copies are read back; a run whose totals differ fails.
Each turns the cycle collector off, which otherwise runs when its root
buffer fills, at sizes unrelated to the inspector.

## Measurement

Counted by `kcode perf:cachegrind` (Devkit 1.9.0) on PHP 8.4.28, one
steady pass; two runs after `--update-baseline` counted the same
instructions:

| Lane | Instructions |
|---|---|
| `property-inspect/opcache` | 13,543,096 |
| `property-inspect/jit` | 10,563,406 |
| `property-apply/opcache` | 39,358,096 |
| `property-apply/jit` | 28,696,440 |

## Alternatives Considered

- **Wait for 5.0.0.** Rejected: E-078 dates the lanes to the next minor
  release, which 4.1.0 already was; a patch that adds tooling only corrects it.
- **Time the operations.** Rejected by §13.4: a time check on a shared runner
  raises false alarms and misses small regressions, where the instruction
  count decides.
- **One lane for both operations.** Rejected: a regression of one would hide
  behind the cost of the other.

## Consequences

### Positive

- A change that slows `inspect()` or `applyChanges()` by more than 1% fails
  the gate until a reviewed commit writes the baseline again.
- 4.1.1 changes no code of `src/`.

### Negative

- CI does not install Valgrind: the gate runs where it is installed, and the
  quality record states where it ran.

## ARFA 1.3

- **P2 Reactive Flow Composition:** the operations that every request's
  validation and sanitization compose keep a measured cost.

## References

- KaririCode Specification 4.8.1, §13.4, §29.1; errata E-078, E-094.
- ADR-014 of this package, and the `AttributeValidator` of kariricode/validator.
- Nicholas Nethercote, Cachegrind (Valgrind user manual, chapter 5).
