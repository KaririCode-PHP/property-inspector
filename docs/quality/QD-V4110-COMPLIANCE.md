# QD-V4110-COMPLIANCE: kariricode/property-inspector

Quality record of version 4.1.3 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`ae7b1d3d3`](https://github.com/KaririCode-PHP/property-inspector/commit/ae7b1d3d3e65d1ddc46db2b609c4e11c516c7646),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 43 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 32 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 8 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | property-inspect: 13,252,092 opcache (-3.61%), 10,399,399 jit (-2.48%); property-apply: 38,574,092 opcache (-3.18%), 27,743,433 jit (-2.73%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 96 tests, 285 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (103 of 103), domain 100.00% (80 of 80); branches: 99.26% (134 of 135), domain 100.00% (108 of 108) | pass |
| Mutation | `composer infection` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 100%, 127 mutants, 0 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 25 tests, 199 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 23 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 9 run, 1 illustrative | pass |

## Reproduction

[CI run 52397783350](https://github.com/KaririCode-PHP/property-inspector/actions/runs/52397783350) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`67bb469639b727382df268c8ebfbef1f890ea2dd`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier review compared the documents with the code; its corrections on internal classes and on unset() are in. This review read every later change, the README, SECURITY.md and the 4.1.3 changelog section. It removed a table of old results from the README and corrected two status entries of the documentation index and one changelog entry. |
| G3: a manual review for P0 issues | Accepted, no P0 | The earlier manual review found no critical defect. It made a subclass of every non-final internal class of PHP 8.4 and copied it: each copy is complete or refused with code 2523. Only comments in src/ changed since. |
| G4: the declared levels have evidence | Accepted | ARFA 1.3 level 1 and ASVS 5.0 level 1 agree in composer.json, README, SPEC-001 and the threat model. The earlier review checked the refusals that SECURITY.md and the threat model name and ran the fail-closed tests; the code and these statements have not changed since. |

The decision covers the commits after that revision as well: they add 4 corrections of documents in the reviewer's own words and this record,
and change nothing else.

One limit stays open, as in 4.1.2: a property with a default value that was removed with unset() has its default again in the copy. The copy shares nested objects with the original, and its constructor does not run. The full test suites, the static analysis and the mutation testing were not repeated by the reviewer. The record QD-V4103 describes an earlier candidate of 4.1.3; the record of the release is QD-V4110.
