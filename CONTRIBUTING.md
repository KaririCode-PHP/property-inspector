# Contributing

## Gates

```bash
composer install            # from composer.lock: kariricode/contract only
kcode init                  # install the toolchain pinned in devkit.php into .kcode/
composer quality            # cs-check, phpstan (max), psalm (1), complexity, tests, conformance, security
composer infection          # mutation testing, MSI >= 80% (needs pcov or Xdebug)
composer sbom               # CycloneDX 1.5 SBOM into sbom.cdx.json
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs this repository's configs (ADR-013). Install once (PHP 8.4+) the release that [`.github/workflows/ci.yml`](.github/workflows/ci.yml) pins by version and SHA-256 (`KCODE_VERSION` and `KCODE_SHA256`): download its `kcode.phar` from the [releases](https://github.com/KaririCode-PHP/devkit/releases), check the SHA-256 against the pinned one and put it on your `PATH` as `kcode`.

## Code rules (KaririCode Spec V4.11.0)

- **Files.** `declare(strict_types=1)`, one type per file, PSR-4, PER Coding Style 3.0.
- **Type docblocks.** Each states:
  - the domain role and non-obvious preconditions;
  - thread-safety and side effects;
  - a usage example (concrete classes);
  - references and `@since`.
- **Prohibited:**
  - parameterless getters;
  - arrays as domain return values;
  - new `object` parameters;
  - magic methods;
  - catches that do not re-throw.

  The one accepted deviation (`object` parameters, ADR-008) is listed exactly in `tests/Conformance/SpecConformanceTest.php`.
- **Exceptions.** A failure of this package is a final class implementing `Exception\PropertyInspectionException` (family `Configuration`, ADR-014), built by a named factory, with a `[PI_<code>]` message that never echoes the cause or a value (ADR-011). Exceptions from handlers and property hooks are never wrapped (ADR-010).
- **Tests.**
  - Every bug fix ships with a test that fails without it.
  - Tests that prove the package's own failures surface as `PropertyInspectionException` carry `#[Group('fail-closed')]`.
  - The semantics of the contract are pinned by the tests named in SPEC-001 §3.

## Decisions and releases

- **ADRs** go in `docs/adr/` using the sections Context, Decision, Alternatives Considered, Consequences, ARFA 1.3 and References.
- **Commits** follow Conventional Commits.
- **Releases** follow Semantic Versioning. Each release is a signed tag (`git tag -s`) on the revision whose gates passed (§32.2).
