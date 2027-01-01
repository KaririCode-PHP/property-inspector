<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-013). Exact versions keep a
// gate result reproducible from the commit that produced it (§32).
return [
    // Specification 4.8.1 §13.4 (E-078): validation, sanitization and
    // transformation run this package on the request path, so instruction
    // lanes keep the speed of inspect() and applyChanges(); kcode
    // perf:cachegrind gates them against the baseline (ADR-015).
    'performance' => [
        'benchmarks' => [
            'property-inspect' => ['script' => 'tools/quality/lane-inspect.php'],
            'property-apply' => ['script' => 'tools/quality/lane-apply.php'],
            'property-apply-mutable' => ['script' => 'tools/quality/lane-apply-mutable.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '12.5.37',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.29.14',
        // §13 cognitive complexity, a PHPStan rule since kcode complexity
        // took over the other budgets from tools/complexity.php.
    ],
];
