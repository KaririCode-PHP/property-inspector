# KaririCode Property Inspector

[![CI](https://github.com/KaririCode-PHP/property-inspector/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/property-inspector/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/property-inspector)](https://packagist.org/packages/kariricode/property-inspector)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Finds the properties of an object that carry an attribute, processes them and writes the values back to a copy.

One inspector serves every processor, and changes are applied to a copy of the
object, so readonly DPOs work.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [The inspection pipeline](#the-inspection-pipeline)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Upgrading](#upgrading)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

### The problem

Every processor that reads declarations from an object (a sanitizer, a validator, a transformer) ends up writing the same reflection loop, and none of them can write the result back to a readonly DPO:

```php
// illustrative — the loop every processor writes today, and where it breaks
foreach ((new ReflectionClass($dto))->getProperties() as $property) {
    foreach ($property->getAttributes(Sanitize::class) as $attribute) {
        $value = $property->getValue($dto);
        // process it... then where does it go?
        $property->setValue($dto, $clean);   // Error: Cannot modify readonly property
    }
}
```

### The solution

The contracts live in `kariricode/contract`. This package implements them, and a processor depends on the contract only:

```php
use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;

final readonly class Sanitizer
{
    public function __construct(
        private PropertyInspector $inspector,       // ReflectionPropertyInspector, bound once
        private PropertyChangeApplier $applier,     // ReflectionChangeApplier, bound once
        private SanitizeEngine $engine,             // the processor's own rules engine
    ) {}

    public function sanitize(object $dto): object
    {
        $this->inspector->inspect($dto, Sanitize::class, $rules = new SanitizeRules());

        return $this->applier->applyChanges($dto, $this->engine->run($rules));   // a new instance
    }
}
```

## Features

### One inspector for every processor

The attribute class is an argument of `inspect()`, so a single `ReflectionPropertyInspector` serves the sanitizer, the validator and the transformer. Matching uses `IS_INSTANCEOF`, so passing an interface selects every attribute that implements it.

### Copy-on-write for readonly DPOs

`ReflectionChangeApplier::applyChanges()` returns a new instance and never writes to the original. Unchanged state is copied as stored, every storage slot exactly once: a parent's private properties are included, and a property redeclared by a subclass is copied once. Changed properties are assigned, so their set hooks run. The constructor does not run, so validate the copy (ADR-006).

### Reflection caching

Reflection metadata and attribute instances are cached per class and attribute class. Values are read on every call, never cached. `clearCache()` empties the cache.

### Exceptions that keep their family

The package's own failures are `Configuration` faults, defects of the calling code or of its declarations, with stable codes (2503–2523), typed `$className` and `$propertyName`, and messages that never echo input (ADR-011, ADR-014). Until 5.0.0 they also stay in `Runtime`, for the callers that catch it. An exception thrown by your handler, for example a `Validation`, reaches the caller unchanged and still maps to a 422 at the edge (ADR-010).

## Requirements

| Requirement | Version |
|---|---|
| PHP | 8.4 or higher |
| kariricode/contract | ^2.12 |

## Installation

```bash
composer require kariricode/property-inspector
```

Bind the implementations to the contracts once:

```php
// illustrative — $container is your application's dependency-injection container
use KaririCode\Contract\Inspection\PropertyChangeApplier;
use KaririCode\Contract\Inspection\PropertyInspector;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

$container->instance(PropertyInspector::class, new ReflectionPropertyInspector());
$container->instance(PropertyChangeApplier::class, new ReflectionChangeApplier());
```

## Usage

Sanitize a readonly DPO: inspect it, process what the handler collected, write the result to a copy.

```php
<?php

declare(strict_types=1);

use KaririCode\Contract\Inspection\PropertyAttributeHandler;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Sanitize
{
    public function __construct(public string $rule) {}
}

final readonly class SignUp
{
    public function __construct(
        #[Sanitize('trim')]
        #[Sanitize('lowercase')]
        public string $email,
        #[Sanitize('trim')]
        public string $name,
    ) {}
}

final class SanitizeRules implements PropertyAttributeHandler
{
    /** @var array<string, mixed> */
    public private(set) array $values = [];

    /** @var array<string, list<string>> */
    public private(set) array $rules = [];

    public function handleAttribute(string $propertyName, object $attribute, mixed $value): void
    {
        $this->values[$propertyName] = $value;
        $this->rules[$propertyName][] = $attribute->rule;
    }
}

$signUp = new SignUp(email: ' Walmir@KaririCode.org ', name: ' Walmir ');

(new ReflectionPropertyInspector())->inspect($signUp, Sanitize::class, $rules = new SanitizeRules());

$changes = [];
foreach ($rules->rules as $property => $list) {
    $changes[$property] = array_reduce($list, static fn(string $v, string $rule): string => match ($rule) {
        'trim' => trim($v),
        'lowercase' => strtolower($v),
    }, $rules->values[$property]);
}

$clean = (new ReflectionChangeApplier())->applyChanges($signUp, $changes);

echo $clean->email;   // walmir@kariricode.org
echo $signUp->email;  // ' Walmir@KaririCode.org ' (the original is untouched)
```

## The inspection pipeline

```
inspect($dpo, Sanitize::class, $handler)
  └─ AttributeAnalyzer (cached per class × attribute class)
       getProperties() → getAttributes(Sanitize::class, IS_INSTANCEOF) → newInstance()
  └─ read every annotated value          (uninitialized → 2507, before any handler call)
  └─ handler->handleAttribute(name, attribute, value)   once per attribute, declaration order

applyChanges($dpo, $changes)
  └─ resolve names                        (unknown → 2520, static → 2521)
  └─ newInstanceWithoutConstructor()      (enum or internal final class → 2523)
  └─ copy every storage slot once, raw    (no set hooks)
  └─ assign each change                   (set hooks run; \Error → 2522)
```

## Limits

- Virtual (hook-only) properties have no storage: they are computed on the copy, never copied ([ADR-006](docs/adr/ADR-006-immutable-change-application.md)).
- Objects whose state is not in declared properties, such as enums and internal classes, cannot be copied (2523) ([ADR-006](docs/adr/ADR-006-immutable-change-application.md)).
- The copy's constructor does not run: validate the copy before trusting it ([SECURITY.md](SECURITY.md)).
- Until the API has generics, static analysis cannot relate the type of an input to the type of its copy ([ADR-008](docs/adr/ADR-008-object-typed-inspection-api.md)).

## Architecture

### Source layout

```
src/
├── Core/
│   ├── ReflectionPropertyInspector.php   implements Contract\Inspection\PropertyInspector
│   ├── ReflectionChangeApplier.php       implements Contract\Inspection\PropertyChangeApplier
│   ├── AttributeAnalyzer.php             internal: cached analysis per class × attribute class
│   ├── AnalyzedClass.php                 internal Value Object
│   └── AnalyzedProperty.php              internal Value Object
└── Exception/
    ├── PropertyInspectionException.php   marker interface, extends Contract\Exception\Configuration (and Runtime until 5.0.0)
    ├── InspectionFailedException.php     2503, 2506, 2507
    └── ChangeRejectedException.php       2520–2523
```

### Key design decisions

| Decision | Rationale | ADR |
|---|---|---|
| Copy-on-write applier | Readonly DPOs cannot be written in place (ARFA P1) | [ADR-006](docs/adr/ADR-006-immutable-change-application.md) |
| Toolchain in the repository | The Specification prevails over the Devkit | [ADR-007](docs/adr/ADR-007-quality-toolchain-and-supply-chain.md) |
| `object` parameters | The domain is any object | [ADR-008](docs/adr/ADR-008-object-typed-inspection-api.md) |
| Implement kariricode/contract 2.12 | Consumers depend on the contract only (§31) | [ADR-009](docs/adr/ADR-009-ecosystem-contract-alignment-3-0.md) |
| Handler and hook exceptions propagate | A `Validation` stays a 422 | [ADR-010](docs/adr/ADR-010-handler-and-hook-exceptions-propagate.md) |
| Stable codes, E-047 messages | One catchable marker; no input in messages | [ADR-011](docs/adr/ADR-011-exception-model-3-0.md) |
| Configuration family, typed data, one code per class in 5.0.0 | The family says who fixes it (E-076); a handler reads names, not messages | [ADR-014](docs/adr/ADR-014-specification-4-8-1-the-family-of-a-misuse.md) |
| P5 by delegation (proposed) | Inspection runs inside a processor's operation | [ADR-012](docs/adr/ADR-012-observability-by-delegation.md) |
| Instruction lanes for the request path | Validation and sanitization run it for every request (E-078) | [ADR-015](docs/adr/ADR-015-instruction-lanes-for-the-request-path.md) |

### Specifications

| Spec | Covers |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-property-inspection-pipeline.md) | Pipeline, contracts, invariants, error codes |

Index of all documents: [docs/README.md](docs/README.md).

## Ecosystem

| Package | Role |
|---|---|
| `kariricode/contract` 2.12 | Defines `Inspection\PropertyInspector`, `PropertyAttributeHandler` and `PropertyChangeApplier` |
| sanitizer, transformer, serializer, validator | Consume the two services through the contract; their handlers implement `PropertyAttributeHandler` |

Spec V4.3.3 §31 routes coupling between components through `kariricode/contract`. On Packagist, as of 2026-10-27, kariricode/sanitizer 1.2.3 and kariricode/validator 1.0.0 still require the 2.x line directly.

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Metric | Value |
|---|---|
| PHP source files | 8 (676 lines) |
| Runtime dependencies | 1 (`kariricode/contract`) |
| Tests | 75 (unit 57 · integration 3 · conformance 15) |
| Line coverage | 100% (pcov) |
| Mutation score | MSI 100% (90 of 90 killed) |
| PHPStan / Psalm | level max / errorLevel 1, no baseline |
| Spec / ARFA / ASVS | V4.3.3 / 1.3 Level 1 / 5.0 Level 1 |

Measured locally on 2026-10-27 against kariricode/contract 2.12.0 built from its sources; details in [QD-V433](docs/quality/QD-V433-COMPLIANCE.md).

## Compatibility

The 5 public types tagged `@api` are covered: within a major version, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.6 §32.3). The 3 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

3.0 is a major release; see [UPGRADE-3.0.md](UPGRADE-3.0.md). In short:

- depend on `kariricode/contract:^2.12`;
- pass the attribute class to `inspect()`;
- make handlers implement `handleAttribute(): void` only;
- write back with `applyChanges()`, which returns a copy;
- catch your own handler's exceptions, because they are no longer wrapped.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); nothing
is in `require-dev`.

```bash
composer install    # the runtime dependencies
kcode init          # the toolchain pinned in devkit.php, into .kcode/
composer test       # the test suites
composer infection  # mutation testing
composer security   # Composer audit and the secret scan
composer perf-cachegrind  # instruction lanes of inspect() and applyChanges() (needs Valgrind)
composer sbom       # CycloneDX SBOM
```

Validation, sanitization and transformation run this package on the request
path, so `composer perf-cachegrind` keeps the speed of `inspect()` and
`applyChanges()`: it counts the instructions of the lanes in
[tools/quality](tools/quality), with OPcache and with the JIT, and fails when
one grows more than 1% over the baseline committed in
`tools/quality/devkit-instructions.json` (KaririCode Specification 4.8.1
§13.4; [ADR-015](docs/adr/ADR-015-instruction-lanes-for-the-request-path.md)).

## Documentation

- [SPEC-001 — Property Inspection Pipeline](docs/spec/SPEC-001-property-inspection-pipeline.md)
- [Architecture decision records](docs/adr) (15)
- [QD-V480-COMPLIANCE: kariricode/property-inspector](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/property-inspector](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433 — Quality Compliance Report](docs/quality/QD-V433-COMPLIANCE.md)
- [Documentation — kariricode/property-inspector](docs/README.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

```bash
git clone https://github.com/KaririCode-PHP/property-inspector.git
cd property-inspector
composer install
kcode init           # the toolchain pinned in devkit.php (KaririCode Devkit, ADR-013)
composer quality     # must pass before opening a PR
composer infection   # MSI >= 80% (needs pcov or Xdebug)
```

Rules and conventions: [CONTRIBUTING.md](CONTRIBUTING.md). Security: [SECURITY.md](SECURITY.md). Changes: [CHANGELOG.md](CHANGELOG.md).

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/property-inspector/issues);
pull requests must pass the CI gates.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
