<?php

declare(strict_types=1);

use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;

require dirname(__DIR__) . '/vendor/autoload.php';

// Run the same script on both revisions. On older code only use generic mode.
$fast = ($argv[1] ?? 'generic') === 'incremental';
$rounds = (int) ($argv[2] ?? 12);
$identity = static fn(array $data): array => $data;
$update = static fn(array $data): array => array_replace($data, ['n' => $data['n'] + 1]);
$disabled = RetentionPolicy::disabled();
foreach (['flat' => range(1, 128), 'nested' => array_fill(0, 16, ['items' => array_fill(0, 16, ['qty' => 1, 'sku' => 'ABC'])])] as $shape => $input) {
    $row = ['n' => 0, 'items' => $input];
    $saved = PayloadState::create($row)->transform($update)->transform($update);
    $cases = [
        'identity' => static function () use ($input, $disabled, $identity, $fast) {
            $state = PayloadState::create($input, $disabled);

            return $fast ? $state->advance() : $state->transform($identity);
        },
        'five' => static function () use ($row, $fast, $update) {
            $state = PayloadState::create($row);
            for ($i = 0; $i < 5; ++$i) {
                $state = $fast ? $state->replaceFields(['n' => $state->data['n'] + 1]) : $state->transform($update);
            }

            return $state;
        },
        'rollback' => static fn() => $saved->revertTo(2),
    ];
    foreach ($cases as $case => $run) {
        $expected = match ($case) {
            'identity' => $input,
            'five' => array_replace($row, ['n' => 5]),
            'rollback' => array_replace($row, ['n' => 1]),
        };
        $result = $run();
        if ($result->data !== $expected || !$result->hasIntactHistory()) {
            throw new RuntimeException("Mismatch in $case");
        }
        $count = $shape === 'flat' ? 120 : 20;
        for ($round = -2; $round < $rounds; ++$round) {
            $start = hrtime(true);
            for ($i = 0; $i < $count; ++$i) {
                $run();
            }
            $elapsed = (hrtime(true) - $start) / (1000 * $count);
            if ($round >= 0) {
                echo "$shape,$case,$round,$elapsed\n";
            }
        }
    }
}
