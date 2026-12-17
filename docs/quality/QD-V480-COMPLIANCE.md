# QD-V480-COMPLIANCE: kariricode/property-inspector

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `948d49d5c63d197eb4af49496821defd708373a9`
(2026-12-17), [run 50125071791](https://github.com/KaririCode-PHP/property-inspector/actions/runs/50125071791), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 4.1.1, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 42 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 30 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 8 file(s) in 16 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4, E-078) | property-inspect 13,543,096 (opcache) and 10,563,406 (jit), property-apply 39,358,096 (opcache) and 28,696,440 (jit) instructions per steady pass, PHP 8.4.28, +0.00% of the baseline (local run; ADR-015) | pass |
| Unit tests | `composer test`, `composer test-conformance` | every suite passes; failOn* set | 87 tests, 348 assertions (62 unit and integration, 25 conformance); `composer security` reruns the 12 of the fail-closed group | pass |
| Mutation | `composer infection` | MSI and covered MSI ≥ 80% | covered-code MSI 100%, mutation code coverage 100%, 0 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (6 passed, 2 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 5 examples: 3 passed, 0 failed, 2 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty.

The conformance suite adds the rules of Specification 4.8.1 §29.2:
`ExceptionShapeTest` holds the shape of §8.4 (final classes, private
constructors, no named constructor that takes its text, no exception built
outside its class) and the names of §18 (E-089: none contradicts its
declaration), and lists `ChangeRejectedException` (codes 2520 to 2523) and
`InspectionFailedException` (2503, 2506, 2507) until 5.0.0 gives each code
its own class (ADR-014); the family rule expects Configuration (E-076) with
the Runtime that stays until 5.0.0; `TestNamesTest` holds the test names of
§19.8. `src/` holds no inline override (E-077), and `perf:audit` reports none
of `KC-PERF-001` to `KC-PERF-008`. `kcode spec:check` warns twice: kcode
1.9.0 checks the rules of 4.8.0, which 4.8.1 keeps (E-093), and the style
set is `@PER-CS3.0`, which the specification accepts.

## Reproduction

CI repeats every row above but the instruction counts on each push to
`main` ([run 50125071791](https://github.com/KaririCode-PHP/property-inspector/actions/runs/50125071791)). CI does not install Valgrind: `composer
perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and
without the JIT; ADR-015).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
| Dependency review in CI needs the repository's dependency graph | author |
