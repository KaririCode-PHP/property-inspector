# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `Provider\PropertyInspectorServiceProvider` binds both services to their contracts in a
  kariricode/contract container, where each application wrote the two bindings. It leaves a contract
  that the container has already as it is. The application lists it: the package does not declare it
  for discovery
  ([ADR-016](docs/adr/ADR-016-a-service-provider-that-the-application-lists.md)).

### Changed

- `kariricode/contract` ^3.0 is required, and 2.x is no longer accepted. This package used none of
  the types that 3.0 removes, so nothing else changes with it. While another package of a project
  asks for 2.x, Composer keeps the release before this one.

### Fixed

- Keep unset properties uninitialized in copies.

### Documentation

- The README, under *Compatibility*, and ADR-006 name what `applyChanges()` refuses since
  4.1.3, an object with state outside its declared properties, as an exception to the
  compatibility promise.
- SECURITY.md describes the supply chain: what the runtime dependency is for, how the
  locks are audited, how the SBOM is written and how releases are signed. CONTRIBUTING.md
  no longer says that some releases are not signed, and names the file of the SBOM.

### Tests

- The instruction lane `property-apply-mutable` counts `applyChanges()` for a class that
  is not readonly, where the applier looks for dynamic and hidden state. Its baseline is
  still to be taken on the reference build.

## [4.1.3] — 2026-12-28

### Fixed

- `applyChanges()` no longer drops dynamic or hidden state silently. It now throws
  `ChangeRejectedException` (2523) for an object that holds dynamic properties,
  a `stdClass` with values included, and for an object whose internal class or
  ancestor keeps hidden state, such as `DateTimeImmutable` or a subclass of
  `ArrayObject`. Until 4.1.2 the copy lost that state without an error, or
  failed when it was used. The contract already excluded these objects.
  Exceptions, `stdClass` and the other classes of PHP and its bundled
  extensions without hidden state, such as `CURLFile`, `SessionHandler` or
  `SoapClient`, and their subclasses are still copied. Any other internal class
  that is not final is refused, a class of a third-party extension (PECL)
  included, even when it has no hidden state. For final internal classes nothing
  changes: PHP itself refuses those that need their own allocation.
  One limit stays as in 4.1.2: a property with a default value that was removed
  with `unset()` has its default again in the copy.

### Documentation

- The README opens with what the package is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- *Upgrading* in the README covers the breaking change of 4.0.0: a handler
  keeps the parameter names of the interface.
- The usage example runs as pasted, and the conformance and security documents
  describe the refusals of `applyChanges()`.

### Changed

- Adopt KaririCode DevKit 1.15.0 and its first-party cognitive
  complexity checks (Specification 4.10.1, E-099), replacing the
  abandoned external rule. CI and release PHAR pins and the tool lock are
  updated; the analysis scope and complexity limits are unchanged.

- The baseline of the instruction counts was measured again on the code of 4.1.2, with PHP 8.4.28 and
  Valgrind 3.24.0, because the old one no longer reproduced within 1% on this build. Applications are
  not affected.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

## [4.1.2] — 2026-12-20

### Changed

- SECURITY.md: private vulnerability reports go to security@kariricode.org,
  and a "Policy boundaries" section states what the policy covers.
  Documentation only; no runtime changes.

## [4.1.1] — 2026-12-17

### Added

- Instruction lanes `property-inspect` and `property-apply`, counted with
  OPcache with and without the JIT, their baseline in
  `tools/quality/devkit-instructions.json` and `composer perf-cachegrind`:
  validation, sanitization and transformation run `inspect()` and
  `applyChanges()` for every request, so Specification 4.8.1 §13.4 (E-078)
  asks for them, which 4.1.0 left out
  ([ADR-015](docs/adr/ADR-015-instruction-lanes-for-the-request-path.md)).
  No code of `src/` changes.

### Fixed

- The quality record called the instruction gate not required; QD-V480 now
  records the lanes.

## [4.1.0] — 2026-12-17

The package declares KaririCode Specification 4.8.1. Its failures move to
the family of a misuse, keep the one their callers catch, and carry their
data typed ([ADR-014](docs/adr/ADR-014-specification-4-8-1-the-family-of-a-misuse.md)).

### Changed

- `PropertyInspectionException` extends `Contract\Exception\Configuration`:
  every failure here is a defect of the calling code or of its
  declarations, which only a change of that code fixes (Specification 4.8.1
  §8.4, E-076). `Category::of()` reads them as Configuration; they keep
  `Runtime` as a supertype until 5.0.0, so a `catch (Runtime)` still
  catches them.
- `extra.kariricode.spec` is 4.8.1; the README carries the Spec badge.
- CI and the release workflow install the published kcode 1.9.0 PHAR,
  pinned by its SHA-256 (`a60e91f4…`).
- The tests of the conformance suite carry `#[Test]` without the `test`
  prefix (§19.8); `theTestsHoldOnlyTheSuitesAndWhatTheyShare` was
  `testsHold…`, a name PHPUnit read as prefixed.

### Added

- `ChangeRejectedException` and `InspectionFailedException` carry `public
  readonly string $className` and `$propertyName`, null when a class cannot
  be copied, so a handler reads them without parsing a message (§8.4).
- `tests/Conformance/ExceptionShapeTest.php` (the shape of §8.4 and the
  names of §18, with the two classes that keep several codes until 5.0.0
  listed) and `TestNamesTest.php` (§19.8); ADR-014; QD-V480.

### Deprecated

- The `Runtime` family of the package's failures, removed in 5.0.0, where
  each of the codes 2503, 2506, 2507 and 2520 to 2523 also gets its own
  class. **Upgrade note:** catch `PropertyInspectionException` or
  `Configuration`.

## [4.0.0] — 2026-12-17

Every call with three or more arguments names them (KaririCode
Specification §30), and the layout is checked against §31. Breaking only
for an implementation of `PropertyAttributeHandler` that renames the
parameters of the interface.

### Changed

- **Breaking for implementations:** a class that implements
  `PropertyAttributeHandler` keeps the parameter names the interface
  declares (`$propertyName`, `$attribute`, `$value`).
  `ReflectionPropertyInspector` calls `handleAttribute()` with named
  arguments (§30), and PHP binds a named argument by the name the
  implementation gives. Every handler of the ecosystem (mapper,
  normalizer, sanitizer, serializer, transformer, validator) already keeps
  them.
- 14 calls with three or more arguments in `src/` name them (§30).
- The lock moves to kariricode/contract 2.16.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run; the type rule of `SpecConformanceTest` reads a
  named argument such as `class:` as no declaration.

## [3.0.1] — 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.
- The composer scripts run kcode's shared checks (complexity, secret scan
  with its self-test, SBOM) in place of the copies under `tools/`.
- `SECURITY.md` maps the package to OWASP ASVS 5.0.
- The release workflow attaches the SBOM that `kcode sbom` writes.

## [3.0.0] — 2026-11-27

Implements the property inspection contracts of kariricode/contract 2.12.0 and drops the package's own interfaces. Migration guide: [UPGRADE-3.0.md](UPGRADE-3.0.md).

### Added

- `Core\ReflectionPropertyInspector`, implementing `KaririCode\Contract\Inspection\PropertyInspector`:
  - `inspect($object, $attributeClass, $handler)` takes the attribute class, so one instance serves every processor;
  - `clearCache()` empties the analysis cache.
- `Core\ReflectionChangeApplier`, implementing `KaririCode\Contract\Inspection\PropertyChangeApplier`. `applyChanges()` returns a copy, so readonly DPOs work (ADR-006).
  - The copy walks the class hierarchy and writes every storage slot exactly once. A readonly property redeclared by a subclass is copied without the `Cannot modify readonly property` error that a level-by-level copy raises.
- `Exception\InspectionFailedException` (2503, 2506, 2507) and `Exception\ChangeRejectedException` (2520–2523). Both are final, in the `Runtime` family, built through named factories, with `[PI_<code>]` messages that never echo the cause or the rejected value (ADR-011).
- ADR-010 (handler and hook exceptions propagate), ADR-011 (exception model), ADR-012 (P5 by delegation, proposed), UPGRADE-3.0.md.

### Changed

- **Breaking.** `require` is `kariricode/contract: ^2.12`; kariricode/exception is no longer a dependency.
- **Breaking.** `Exception\PropertyInspectionException` is an interface extending `Contract\Exception\Runtime`.
- **Breaking.** Exceptions thrown by the handler, or by the object's own property hooks, propagate unchanged. Codes 2501, 2502, 2504 and 2505 are retired, and an uninitialized annotated property is 2507 instead of 2503 (ADR-010, ADR-011).
- **Breaking.** Static properties are ignored by the inspector and rejected by the applier.
- The analyzer caches per class and attribute class and returns Value Objects (`AnalyzedClass`, `AnalyzedProperty`). It is internal.
- ADR-006 and ADR-009 are accepted and describe the implementation. ADR-002 and ADR-004 are superseded. ADR-005 and ADR-008 are amended. SPEC-001, README, QD-V433 and the threat model describe 3.0.
- Repository URLs point to `KaririCode-PHP/property-inspector`.
- The toolchain comes from KaririCode Devkit, pinned in `devkit.php`, and runs the root configs (ADR-013): `require-dev` is gone, `composer.lock` holds kariricode/contract 2.12.0 only, and `composer security` also audits the toolchain. CI installs kcode 1.2.1 by version and SHA-256. The gates and commands of ADR-007 are unchanged.

### Removed

- **Breaking.** `Contract\AttributeAnalyzer`, `Contract\PropertyInspector`, `Contract\PropertyAttributeHandler` and `Contract\PropertyChangeApplier`, replaced by `KaririCode\Contract\Inspection\*`.
- **Breaking.** The root `AttributeAnalyzer`, `Utility\PropertyInspector` and `Utility\PropertyAccessor`. Writes go through `PropertyChangeApplier`, on a copy.

## [2.1.0] — 2026-10-27

### Fixed

- `PropertyInspector::inspect()` no longer wraps a `PropertyInspectionException` from the analyzer a second time. The original code (2501, 2503, 2506) reaches the caller (ADR-004).
- `AttributeAnalyzer::analyzeObject()` wraps exceptions thrown by attribute constructors as code 2506 instead of letting them escape (ADR-005).

### Added

- `PropertyInspectionException::failedToAnalyzeObjectException()` (code 2506).
- `composer.json` metadata `extra.kariricode.{arfa, asvs, spec, error-code-range}` (Spec V4.3.3 §4). The range `PI-2500–2599` is pending registration.
- Conformance suite `tests/Conformance/` for the V4.3.3 rules, with exact deviation lists (ADR-008, ADR-009).
- Tests:
  - uninitialized properties;
  - attribute instance caching;
  - handler failures;
  - PHP 8.4 asymmetric visibility and `set` hooks;
  - the readonly limitation.
- Tooling (ADR-007):
  - `tools/complexity.php`, `tools/secret-scan.php` and `tools/sbom.php`;
  - Infection;
  - root `phpunit.xml.dist`, `phpstan.neon`, `psalm.xml`, `.php-cs-fixer.dist.php`;
  - committed `composer.lock`;
  - CI actions pinned by commit SHA.
- Documentation:
  - `docs/README.md`, ADR-004 to ADR-009;
  - `docs/quality/QD-V433-COMPLIANCE.md`, `docs/security/THREAT-MODEL.md`;
  - SECURITY.md, CONTRIBUTING.md, this changelog.

### Changed

- **Exception constants** are typed (`const int`).
- **Type docblocks** state role, preconditions, thread-safety, side effects, example, references and `@since`.
- **Docs layout:** `docs/adr/` and `docs/spec/`.
- **ADRs** were rewritten in the V4.3.3 format:
  - section references that did not exist in the Specification were removed;
  - ADR-002 now gives dependency inversion, not interface segregation, as its rationale.
- **Tests:**
  - test doubles defined inline in the integration test moved to `tests/Fixture/`;
  - stubs replace mocks without expectations (no PHPUnit notices).
- **CI** runs the Composer gates instead of the Devkit; `code-quality.yml` was folded into `ci.yml`.

## [2.0.0] — 2026-03-03

### Changed

- PHP `^8.4`, `kariricode/contract ^2.8`.
- `clearCache()` added to `Contract\AttributeAnalyzer`, a breaking change for implementers (ADR-002).
- `@throws` on `analyzeObject()` corrected (ADR-003).

### Removed

- Dead `setAccessible()` calls (ADR-001).

[3.0.1]: https://github.com/KaririCode-PHP/property-inspector/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/KaririCode-PHP/property-inspector/compare/v2.1.0...v3.0.0
[2.1.0]: https://github.com/KaririCode-PHP/property-inspector/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/KaririCode-PHP/property-inspector/compare/v1.2.3...v2.0.0
