# Threat Model — kariricode/property-inspector

| Field | Value |
|---|---|
| Version | 4.1.3 |
| Assurance | OWASP ASVS 5.0 Level 1 (declared in `composer.json`) |
| Date | 2026-10-27 |

## Scope and trust boundaries

The component runs inside the application process and has no network, file or database access. Its trust boundaries:

- **Caller → inspector and applier.** Code supplies the object, the attribute class and the change set.
- **Object values.** They may hold untrusted user input.
- **Attribute classes.** Their constructors run when attributes are instantiated.
- **Change sets.** Their keys may come from a processor that maps request fields.

## Threats

| ID | Threat | Mitigation | Residual |
|---|---|---|---|
| T1 | Reflection bypasses encapsulation: private state is read, and a copy is written | Inspection never writes; the applier writes only a new instance, never the original; static properties are rejected (2521) | A caller that builds change keys from input can set any instance property of the copy |
| T2 | Code runs when attributes are instantiated | Only classes declared in code are instantiated; failures are wrapped (2503, 2506) | Inspecting objects whose class is chosen by input |
| T3 | Exception messages leak input | Messages never contain the cause's message or a rejected value; a change-set key appears only when it is an ASCII identifier of at most 64 characters (E-047, ADR-011) | None known |
| T4 | Unbounded cache growth in long-running workers | The cache is keyed by class and attribute class, bounded by the code loaded in the process; `clearCache()` | Applications must supply a fixed trusted set of class and attribute names; processes that generate classes at runtime must clear it |
| T5 | Supply chain tampering | Committed lock, `composer audit`, CycloneDX SBOM, SHA-pinned CI, signed tags | Signing happens at release time |
| T6 | A copy skips constructor invariants | Reject unsupported object state (2523); for supported objects validate the copy, not the original (sanitize, then validate) | A processor that returns the copy unvalidated |

## ASVS 5.0 requirement map

The target is level 1; level 2 rows are listed where the component already helps. ASVS verifies applications, so each row names what the component does and what stays with the application. Requirement texts: [OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the component does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.3.2 dynamic code | 1 | attributes are instantiated only from classes declared in code, and a failure is wrapped with the cause kept (2503, 2506) | never inspect objects whose class input chooses | `ExceptionModelTest::theCauseIsKeptButNeverEchoed`, T2 |
| V15.1.2 SBOM | 2 | committed lock, `composer audit`, CycloneDX SBOM, SHA-pinned CI | keep the application's own inventory | `composer security`, `composer sbom` (T5) |
| V15.2.2 resource-demanding functionality | 2 | the attribute cache is keyed by class and attribute class, so it is bounded by the code loaded; `clearCache()` empties it | clear it in processes that generate classes at run time | `attributeInstancesAreSharedUntilTheCacheIsCleared` |
| V15.3.3 mass assignment | 2 | inspection never writes; the applier writes only a new instance, never the original, and refuses static properties (2521) | build change keys from your own property names, never from request field names, and validate the copy | `inspectingNeverWritesToTheObject`, `theCopyHoldsTheChangesAndTheReadonlyOriginalIsUntouched`, `aStaticPropertyCannotBeChanged`, `theCopyIsValidatedNotTheOriginal` |
| V16.5.1 generic error messages | 2 | messages never contain the cause's message or a rejected value; a change-set key appears only as an ASCII identifier of at most 64 characters (E-047, ADR-011) | answer clients without exception messages | `theCauseIsKeptButNeverEchoed`, `aPropertyNameThatIsNotAnIdentifierIsNotEchoed`, `identifiersUpToSixtyFourCharactersAreShown` |
| V16.5.3 fail securely | 2 | every `catch` rethrows a coded exception; none continues with a partial result | — | `SpecConformanceTest::everyCatchFailsClosed` |
