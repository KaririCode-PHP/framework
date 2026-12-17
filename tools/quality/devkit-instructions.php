<?php

declare(strict_types=1);

/*
 * The workload behind docs/explanation/the-cost-of-the-arfa-core.md, for
 * kcode perf:cachegrind (Spec 4.6 §13.4): Devkit passes the number of
 * passes in $argv[1] and counts the instructions of one steady pass. A pass
 * runs a pipeline of five pure stages 100 times over a 1 KB payload under
 * full retention, then evaluates 32 threshold rules on the last run.
 */

use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$passes = (int) ($argv[1] ?? 1);
$data = [];

for ($i = 0; $i < 20; ++$i) {
    $data['field_' . $i] = str_repeat('x', 40);
}

$pipeline = new StatePipeline([
    Stage::data('upper', static fn(array $d): array => array_replace($d, ['field_0' => strtoupper($d['field_0'])])),
    Stage::data('lower', static fn(array $d): array => array_replace($d, ['field_1' => strtolower($d['field_1'])])),
    Stage::data('count', static fn(array $d): array => [...$d, 'count' => count($d)]),
    Stage::data('trim', static fn(array $d): array => array_replace($d, ['field_2' => trim($d['field_2'])])),
    Stage::data('done', static fn(array $d): array => [...$d, 'done' => true]),
]);
$rules = [];

for ($i = 0; $i < AdaptiveControl::MAX_RULES; ++$i) {
    $rules[] = new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 1000.0 + $i, action: AdaptationAction::alert('rule'));
}

$control = new AdaptiveControl($rules);

for ($pass = 0; $pass < $passes; ++$pass) {
    $run = null;

    for ($i = 0; $i < 100; ++$i) {
        $run = $pipeline->run(PayloadState::create(data: $data));
    }

    $control->evaluate($run);
}
