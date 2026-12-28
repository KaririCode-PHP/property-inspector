# QD-V4103-COMPLIANCE: kariricode/property-inspector

**Status: INCOMPLETE — not admitted.** Candidate 4.1.3. Normative target:
Specification 4.10.3, DevKit 1.14.2, Contract 2.17.2. The historical
Specification 4.8.1 declaration, ARFA 1.3 level 1 and ASVS 5.0 level 1
declarations remain unchanged. The historical QD-V480 record remains intact.

## Candidate and independent review

Measured source candidate: `64005709b3f9cd86dc6e47040ef08fabe59dd7df`,
tree `d955c4b90ca73da6c4155d37fc070dcd3f83f8c5`. This evidence-only
document does not change the measured runtime, tests or dependency locks.
Predecessor `87fea2d` passed hosted CI run 52037125136 with 87 tests,
355 assertions and 100% MSI; those receipts are not successor admission.

Review of all eight production files identified a missing enforcement of
the declared-state precondition of the PropertyChangeApplier contract and
ADR-006. Unsupported internal state and actual dynamic properties are
now refused before copying. Four independent regression cases failed
before this correction. The existing exception family and code 2523,
signature, and supported shallow-copy behavior are retained; existing
native allocation failures preserve their original cause. A user-defined
object permitting dynamic properties but containing only declared state
remains supported.

## Local verification

Official DevKit 1.14.2, locked toolchain/runtime, PHP 8.4.29 except as noted.

| Control | Result |
| --- | --- |
| Coding standard | PASS — 43 files, zero fixes |
| PHPStan / Psalm | PASS — max / level 1, zero errors |
| PHPUnit | PASS — 92 tests, 378 assertions |
| Fail-closed tests | PASS — 16 tests, 52 assertions |
| Complexity | PASS — 31 methods, zero breaches |
| Algorithmic audit | PASS — eight files, zero findings |
| Infection | PASS — 118/118 directly killed; MSI, covered MSI, mutation coverage 100%; zero errors/timeouts |
| Xdebug 3.4.5 Unit + Integration | PASS — 67 tests, 179 assertions; 102/102 lines, 129/130 branches (99.23%); Core 79/79 lines, 103/103 branches |
| Documentation | PASS — three executable examples, two illustrative; lint 26 files, references 18, verification zero issues |
| Composer validation and ordinary runtime/toolchain audits | PASS — zero advisories |
| Secret scan and self-test | PASS |
| SBOM | PASS — 106 components, 195 edges, zero unresolved requirements |
| spec:check | PASS — six passed, two warnings: historical version declaration; accepted PER-CS3.0 alias |
| Hosted CI on successor | NOT_RUN at evidence preparation |

Path coverage is diagnostic (54/102); no claim of full path coverage.

## Instruction-count benchmark

DevKit perf:cachegrind ran both exact predecessors and candidate against
the same verified official PHP 8.4.28 OCI runtime and Valgrind 3.24.0.
The committed four-lane baseline and tolerance (1%) are unchanged.
The restored OCI build matches the PHP patch version but is not the
historical distro build; same-runtime A/B controls its effect.

| Lane | Committed baseline | Predecessor | Candidate | Baseline change |
| --- | ---: | ---: | ---: | ---: |
| Inspect / OPcache | 13,748,099 | 13,252,092 | 13,252,092 | -3.6078% |
| Inspect / JIT | 10,664,406 | 10,399,399 | 10,399,399 | -2.4850% |
| Apply / OPcache | 39,840,099 | 38,453,092 | 38,574,092 | -3.1777% |
| Apply / JIT | 28,521,440 | 27,689,433 | 27,743,433 | -2.7278% |

All four lanes pass. Same-runtime A/B changes: inspect 0%/0%; apply
+0.315%/+0.195%. Candidate DevKit evidence digest:
`7aca88c6392d8f97214bcc24bde50fee22911bca5a91fb8124029dbae29298e6`.

## Admission disposition (§29.3)

- G1: local automated results above; successor hosted CI and admission evidence remain pending.
- G2: README quickstart and examples execute; complete independent C1–C5 content review remains open.
- G3: open; the independent review produced a corrected precondition finding. No automatic no-P0 certification is asserted.
- G4: historical ARFA/ASVS declarations present; no elevation or target-Specification declaration is made without admission.
- G5: open. ADR-014 documents historical multicode classes InspectionFailedException (2503, 2506, 2507) and ChangeRejectedException (2520–2523), and the dual Configuration/Runtime family. The public ReflectionPropertyInspector constructor also references an internal analyzer (ADR-009). These are explicit compatibility debt, not a claim of zero antipatterns. The major transition requires owner approval and consumer migration.
- G6: NOT_RUN on the exact successor. Ordinary Composer audits and secret
  checks do not substitute for the six-provider independent gate and
  candidate-bound receipt. No release is authorized by this report.
