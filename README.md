# KaririCode Property Inspector

[![CI](https://github.com/KaririCode-PHP/property-inspector/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/property-inspector/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/property-inspector)](https://packagist.org/packages/kariricode/property-inspector)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Finds the properties of an object that carry an attribute, processes them and writes the values back to a copy.

PHP attributes let an object declare its own rules, such as `#[Sanitize('trim')]`
on a property, but every tool that acts on them writes the same reflection
loop, and a readonly object cannot take the result in place. This package does
both steps: it reads the declarations and writes the result to a copy. With it you can build a sanitizer, a validator, a mapper or a
serializer driven by attributes, encrypt or mask the fields an attribute marks,
or produce a changed copy of a readonly object by property name.

It works on plain objects in any PHP 8.4 project. It needs no framework, no
container and no running service.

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
- [Errors](#errors)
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

Two services, each used through an interface of
[kariricode/contract](https://github.com/KaririCode-PHP/contract). The
inspector finds the properties that carry an attribute and passes each one to
your handler, with the attribute and the current value. The applier takes the
new values by property name and returns a copy.

| You want to | Use | See |
|---|---|---|
| Act on the properties an attribute marks: validate, collect, export | `ReflectionPropertyInspector` and your handler | [Usage](#usage) |
| Change some properties of a readonly object | `ReflectionChangeApplier` alone | [Change a readonly object](#change-a-readonly-object) |
| Clean or convert an object and keep the original | both | [Usage](#usage) |
| Write a library that others can plug an inspector into | the interfaces of `kariricode/contract` | [A processor of your own](#a-processor-of-your-own) |

The boundaries: this package finds, reads and copies. What a rule means, the
order of the steps and the validation of the copy belong to your handler and
your application. When you only need ready-made rules, the KaririCode packages
sanitizer, validator, transformer, normalizer, serializer and mapper have them
and accept this package as their inspector.

## Features

- **[One inspector for every processor](#usage).** The attribute class is an
  argument of each call, so one instance serves all your processors. Pass an
  interface or a base class to select every attribute that implements or
  extends it. Repeated attributes arrive one by one, in declaration order.
- **[All or nothing](#the-inspection-pipeline).** The object's own properties
  are read whatever their visibility, and every value is read before the first
  call to your handler, so a failed inspection never leaves it half filled.
- **[Copy-on-write](#change-a-readonly-object).** `applyChanges()` returns a new
  instance, readonly classes included, and never writes to the original. Unchanged state is copied as stored; a changed
  property is assigned, so its set hook runs. The constructor does not run, so
  validate the copy.
- **[Metadata cache](docs/spec/SPEC-001-property-inspection-pipeline.md).**
  Reflection and attribute instances are kept per class and attribute class;
  values are read on every call. `clearCache()` empties the cache. Use trusted
  attribute classes, and do not modify an attribute instance in a handler: it
  is shared.
- **[One provider for a container](#installation).** It binds both services to
  their contracts, and leaves alone what the application bound itself.
- **[Failures that say whose they are](docs/adr/ADR-011-exception-model-3-0.md).**
  A wrong declaration or change set raises an exception of this package, with
  a stable code (2503 to 2523), the class and property as typed data, and no
  value in the message. What your handler throws, and an `\Exception` of a
  property hook, reach the caller unchanged, so a validation failure can still
  become a 422. An `\Error` raised while a value is assigned becomes code 2522.

## Requirements

| Requirement | Version |
|---|---|
| PHP | 8.4 or higher |
| kariricode/contract | ^3.0 |

## Installation

In an existing Composer project, run:

```bash
composer require kariricode/property-inspector
```

If the application has a container, one provider binds both services to their
contracts:

```php
// illustrative — $container is your application's dependency-injection container
use KaririCode\PropertyInspector\Provider\PropertyInspectorServiceProvider;

new PropertyInspectorServiceProvider()->register($container);
```

An application on `kariricode/framework` lists it with its other providers: it
is not discovered from the package
([ADR-016](docs/adr/ADR-016-a-service-provider-that-the-application-lists.md)).
A contract that the container has already keeps the implementation that you
bound.

## Usage

Sanitize a readonly object: inspect it, process what the handler collected,
write the result to a copy. Save the program as `example.php` next to `vendor/`
and run `php example.php`; it prints the cleaned e-mail and then the original.

```php
<?php

declare(strict_types=1);

use KaririCode\Contract\Inspection\PropertyAttributeHandler;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;

require_once 'vendor/autoload.php'; // run from the Composer project directory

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

assert($clean->email === 'walmir@kariricode.org');
assert($signUp->email === ' Walmir@KaririCode.org ');
echo $clean->email, PHP_EOL;   // walmir@kariricode.org
echo $signUp->email, PHP_EOL; // original is untouched
```

### Change a readonly object

`ReflectionChangeApplier` also works alone, for a change by property name that
you know at run time. The original keeps its values:

```php
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;

final readonly class Price
{
    public function __construct(public int $cents, public string $currency) {}
}

$listed = new Price(cents: 1990, currency: 'BRL');
$reduced = (new ReflectionChangeApplier())->applyChanges($listed, ['cents' => 1490]);

assert($reduced->cents === 1490 && $reduced->currency === 'BRL');
assert($listed->cents === 1990);
```

### A processor of your own

A processor that others will install depends on the contracts only, and the
application chooses the implementation:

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

## The inspection pipeline

```text
inspect($dpo, Sanitize::class, $handler)
  └─ AttributeAnalyzer (cached per class × attribute class)
       getProperties() → getAttributes(Sanitize::class, IS_INSTANCEOF) → newInstance()
  └─ read every annotated value          (uninitialized → 2507, before any handler call)
  └─ handler->handleAttribute(name, attribute, value)   once per attribute, declaration order

applyChanges($dpo, $changes)
  └─ check where the state lives          (hidden or dynamic state → 2523)
  └─ resolve names                        (unknown → 2520, static → 2521)
  └─ newInstanceWithoutConstructor()      (enum or most internal final classes → 2523)
  └─ copy every storage slot once, raw    (no set hooks)
  └─ assign each change                   (set hooks run; \Error → 2522)
```

## Limits

- A private property of a parent class is not inspected; it is copied ([SPEC-001](docs/spec/SPEC-001-property-inspection-pipeline.md)).
- Virtual (hook-only) properties have no storage: they are computed on the copy, never copied ([ADR-006](docs/adr/ADR-006-immutable-change-application.md)).
- Objects whose state is not represented entirely by declared user-defined properties (an internal class or ancestor that keeps hidden state, such as `DateTimeImmutable` or `ArrayObject`, and actual dynamic state), and enums that cannot be instantiated, are rejected (2523). Exceptions and the classes of PHP and its bundled extensions without hidden state, such as `stdClass` or `CURLFile`, are copied, subclasses included; every other non-final class of a third-party extension is rejected. An unchanged property removed with `unset()` stays unset in the copy ([ADR-006](docs/adr/ADR-006-immutable-change-application.md)).
- The copy is shallow with respect to nested objects and references. Keep handlers and hooks free of mutations to shared state.
- The copy's constructor does not run: validate the copy before trusting it ([SECURITY.md](SECURITY.md)).
- `applyChanges()` also writes private and protected properties: take the names from your own code, never from the fields of a request ([SECURITY.md](SECURITY.md)).
- Until the API has generics, static analysis cannot relate the type of an input to the type of its copy ([ADR-008](docs/adr/ADR-008-object-typed-inspection-api.md)).

## Architecture

### Source layout

```text
src/
├── Core/
│   ├── ReflectionPropertyInspector.php   implements Contract\Inspection\PropertyInspector
│   ├── ReflectionChangeApplier.php       implements Contract\Inspection\PropertyChangeApplier
│   ├── AttributeAnalyzer.php             internal: cached analysis per class × attribute class
│   ├── AnalyzedClass.php                 internal Value Object
│   └── AnalyzedProperty.php              internal Value Object
├── Provider/
│   └── PropertyInspectorServiceProvider.php   binds both contracts in a container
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
| A provider that the application lists (proposed) | Discovered, it would stop an application that binds the contracts in a provider of its own | [ADR-016](docs/adr/ADR-016-a-service-provider-that-the-application-lists.md) |

### Specifications

| Spec | Covers |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-property-inspection-pipeline.md) | Pipeline, contracts, invariants, error codes |

Index of all documents: [docs/README.md](docs/README.md).

## Ecosystem

| Package | Role |
|---|---|
| `kariricode/contract` ^3.0 | Defines `Inspection\PropertyInspector`, `PropertyAttributeHandler` and `PropertyChangeApplier` |
| sanitizer, transformer, serializer, normalizer, mapper | Use both services through the contract; their handlers implement `PropertyAttributeHandler` |
| validator | Uses the inspector through the contract |

These packages depend on the contract and suggest this one as its
implementation (Specification §31). In 5.0.0 the exceptions of this package
leave the `Runtime` family and stay in `Configuration`
([ADR-014](docs/adr/ADR-014-specification-4-8-1-the-family-of-a-misuse.md)):
catch the package's marker `PropertyInspectionException`, or `Configuration`.

## Errors

Both exceptions implement `PropertyInspectionException` and carry `$className`
and `$propertyName`.

| Code | Exception | Thrown when |
|---|---|---|
| 2503 | `InspectionFailedException` | an attribute cannot be instantiated |
| 2506 | `InspectionFailedException` | the constructor of an attribute throws |
| 2507 | `InspectionFailedException` | a property that carries the attribute is not initialized |
| 2520 | `ChangeRejectedException` | no writable property has the given name |
| 2521 | `ChangeRejectedException` | the named property is static |
| 2522 | `ChangeRejectedException` | the property rejects the new value |
| 2523 | `ChangeRejectedException` | the class cannot be copied |

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The record holds the results of the tests, the static analysis, the complexity checks and the mutation testing. The package has 9 source files and one runtime dependency, `kariricode/contract`.

## Compatibility

The 6 public types tagged `@api` are covered: within a major version, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). The 3 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

4.1.3 makes one exception, to correct a wrong result: `applyChanges()` refuses an object that has state outside its declared properties (`ChangeRejectedException`, 2523). 4.1.2 gave a copy without that state, or a copy that failed when you used it. Refused are ([Limits](#limits)):

- an object with dynamic properties, such as a `stdClass` with values;
- an object of an internal class that keeps hidden state, such as `DateTimeImmutable` or `ArrayObject`, or of a subclass of one;
- an object of a third-party extension's class that is not final, or of a subclass of one, even when it keeps no hidden state, because PHP cannot tell whether it does.

Keep the state in declared properties, or write a `PropertyChangeApplier` of your own for a class that you cannot change. The exception did not wait for 5.0, because until then a copy could lose data without an error ([ADR-006](docs/adr/ADR-006-immutable-change-application.md)).

## Upgrading

**From 3.x to 4.0.** A class that implements `PropertyAttributeHandler` must keep
the parameter names of the interface: `$propertyName`, `$attribute` and `$value`.
The inspector calls `handleAttribute()` with named arguments, so a renamed
parameter makes PHP throw an `Error`. Nothing else changes.

**From 2.x to 3.0.** See [UPGRADE-3.0.md](UPGRADE-3.0.md). In short:

- depend on `kariricode/contract:^3.0`;
- pass the attribute class to `inspect()`;
- make handlers implement `handleAttribute(): void` only;
- write back with `applyChanges()`, which returns a copy;
- catch your own handler's exceptions, because they are no longer wrapped.

## Development

The tools come from
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`); nothing
is in `require-dev`.

`kcode` is the release that [`.github/workflows/ci.yml`](.github/workflows/ci.yml)
pins by version and SHA-256 (`KCODE_VERSION` and `KCODE_SHA256`). Download
`kcode.phar` from that
[release](https://github.com/KaririCode-PHP/devkit/releases), check its SHA-256
against the pinned one and put it on your `PATH` as `kcode`, once. Then:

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
`tools/quality/devkit-instructions.json` (KaririCode Specification 4.11.0
§13.4; [ADR-015](docs/adr/ADR-015-instruction-lanes-for-the-request-path.md)).

## Documentation

- [SPEC-001 — Property Inspection Pipeline](docs/spec/SPEC-001-property-inspection-pipeline.md)
- [Architecture decision records](docs/adr) (16)
- [QD-V4110-COMPLIANCE: kariricode/property-inspector 4.1.3](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V4103-COMPLIANCE: kariricode/property-inspector](docs/quality/QD-V4103-COMPLIANCE.md)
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
