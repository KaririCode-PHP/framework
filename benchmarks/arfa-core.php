<?php

declare(strict_types=1);

/**
 * What the ARFA core costs: the same five pure stages run as plain closures
 * and as a StatePipeline over a PayloadState, at three payload sizes, under
 * full, disabled and sealed retention; next to them, the SHA-256 each state
 * computes (ARFA 1.3 invariant I4), xxh128 for comparison, and one
 * evaluation of 32 threshold rules.
 *
 * Usage (from the repository root, after composer install):
 *   php -d opcache.enable_cli=1 benchmarks/arfa-core.php [repetitions]
 *
 * Reports the median of 7 runs, in microseconds. Numbers are
 * machine-specific: compare the rows of one run, not the runs of two
 * machines (docs/explanation/the-cost-of-the-arfa-core.md).
 */

use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\HistoryProtection;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;

require dirname(__DIR__) . '/vendor/autoload.php';

$repetitions = max(10, (int) ($argv[1] ?? 2000));

/** @return array<string, string> fields of 40 characters each */
$payload = static function (int $fields): array {
    $data = [];

    for ($i = 0; $i < $fields; ++$i) {
        $data['field_' . $i] = str_repeat('x', 40);
    }

    return $data;
};

/** Microseconds per call of $run: the median of 7 runs of $times calls. */
$time = static function (Closure $run, int $times): float {
    $samples = [];

    for ($sample = 0; $sample < 7; ++$sample) {
        $start = hrtime(true);

        for ($i = 0; $i < $times; ++$i) {
            $run();
        }

        $samples[] = (hrtime(true) - $start) / $times / 1000;
    }

    sort($samples);

    return $samples[3];
};

$steps = [
    static fn(array $d): array => array_replace($d, ['field_0' => strtoupper($d['field_0'])]),
    static fn(array $d): array => array_replace($d, ['field_1' => strtolower($d['field_1'])]),
    static fn(array $d): array => [...$d, 'count' => count($d)],
    static fn(array $d): array => array_replace($d, ['field_2' => trim($d['field_2'])]),
    static fn(array $d): array => [...$d, 'done' => true],
];
$stages = [];

foreach ($steps as $i => $step) {
    $stages[] = Stage::data('step-' . $i, $step);
}

$pipeline = new StatePipeline($stages);
$sealing = RetentionPolicy::full()->sealedWith(new HistoryProtection(
    seal: static fn(array $d): array => array_replace($d, ['field_0' => strrev($d['field_0'])]),
    unseal: static fn(array $d): array => array_replace($d, ['field_0' => strrev($d['field_0'])]),
));

echo '| Payload (serialized) | 5 plain closures | Pipeline, full retention | Pipeline, retention disabled | Pipeline, sealed full retention | Extra per stage (full) | One SHA-256 of the data | One xxh128 of the data |', PHP_EOL;
echo '|---|---|---|---|---|---|---|---|', PHP_EOL;

foreach ([20, 200, 2000] as $fields) {
    $data = $payload($fields);
    $bytes = serialize($data);
    $times = $fields >= 2000 ? intdiv($repetitions, 10) : $repetitions;

    $plain = $time(static function () use ($steps, $data): void {
        $d = $data;

        foreach ($steps as $step) {
            $d = $step($d);
        }
    }, $times);
    $full = $time(static fn(): mixed => $pipeline->run(PayloadState::create(data: $data)), $times);
    $disabled = $time(static fn(): mixed => $pipeline->run(PayloadState::create(data: $data, retention: RetentionPolicy::disabled())), $times);
    $sealed = $time(static fn(): mixed => $pipeline->run(PayloadState::create(data: $data, retention: $sealing)), $times);
    $sha256 = $time(static fn(): string => hash('sha256', serialize($data)), $times);
    $xxh128 = $time(static fn(): string => hash('xxh128', serialize($data)), $times);

    printf(
        '| %s B | %.1f µs | %.1f µs | %.1f µs | %.1f µs | %.1f µs | %.1f µs | %.1f µs |%s',
        number_format(strlen($bytes)),
        $plain,
        $full,
        $disabled,
        $sealed,
        ($full - $plain) / count($steps),
        $sha256,
        $xxh128,
        PHP_EOL,
    );
}

$rules = [];

for ($i = 0; $i < AdaptiveControl::MAX_RULES; ++$i) {
    $rules[] = new ThresholdRule(metric: 'processor.step-' . ($i % 5) . '.duration', comparison: Comparison::Above, threshold: 1000.0, action: AdaptationAction::alert('rule ' . $i));
}

$control = new AdaptiveControl($rules);
$run = $pipeline->run(PayloadState::create(data: $payload(20)));
printf('%sAdaptiveControl::evaluate() with %d rules: %.1f µs%s', PHP_EOL, AdaptiveControl::MAX_RULES, $time(static fn(): array => $control->evaluate($run), $repetitions), PHP_EOL);
printf('PHP %s, OPcache %s, JIT %s%s', PHP_VERSION, (bool) ini_get('opcache.enable_cli') ? 'on' : 'off', ini_get('opcache.jit_buffer_size') !== '0' && (bool) ini_get('opcache.enable_cli') && ini_get('opcache.jit') !== 'disable' && ini_get('opcache.jit') !== '0' ? 'configured' : 'off', PHP_EOL);
