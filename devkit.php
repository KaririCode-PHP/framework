<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-011). Versions are exact,
// so every run uses the toolchain the gates were last verified with (§32).
return [
    // Spec 4.6 §13.4: docs/explanation/the-cost-of-the-arfa-core.md rests on
    // this workload; kcode perf:cachegrind gates its instructions against the
    // baseline.
    'performance' => [
        'benchmarks' => [
            'arfa-core' => ['script' => 'tools/quality/devkit-instructions.php'],
        ],
        'modes' => ['opcache'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.10',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
