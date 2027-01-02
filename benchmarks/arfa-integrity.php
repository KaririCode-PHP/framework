<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;

require dirname(__DIR__) . '/vendor/autoload.php';

function verify(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$legacy = json_decode(file_get_contents(__DIR__ . '/history-v4.2.json'), true, flags: JSON_THROW_ON_ERROR);
$state = PayloadState::create(['n' => 0]);
verify(count($legacy) === 2, 'Incomplete legacy history');
foreach ($legacy as $row) {
    verify($state->hash === $row['inputHash'], 'Legacy input changed');
    $state = $state->transform(static fn () => $row['snapshot']);
    verify($state->version === $row['version'] && $state->hash === $row['outputHash'], 'Legacy output changed');
}
verify($state->hasIntactHistory() && $state->revertTo(2)?->data === ['n' => 1], 'Legacy replay failed');

$item = (object) ['n' => 1];
try {
    $state->transform(static fn () => $item);
    throw new RuntimeException('Published a mutable snapshot');
} catch (\KaririCode\Framework\Exception\UnhashableDataException) {
    verify($state->hasIntactHistory(), 'Failed publication damaged the predecessor');
}
$n = 1;
$value = ['n' => &$n];
$state = $state->transform(static fn () => $value);
$n = 2;
verify($state->data === ['n' => 1] && $state->hasIntactHistory(), 'Reference mutated snapshot');

$times = max(1, (int) ($argv[1] ?? 100));
function measure(string $label, Closure $run, int $times): void
{
    $run();
    $samples = [];
    for ($round = 0; $round < 7; ++$round) {
        $start = hrtime(true);
        for ($i = 0; $i < $times; ++$i) {
            $run();
        }
        $samples[] = round((hrtime(true) - $start) / (1000 * $times), 3);
    }
    sort($samples);
    echo $label, ',', implode(',', $samples), PHP_EOL;
}

echo "case,min_us,p2,p3,median_us,p5,p6,max_us\n";
$document = str_repeat('x', 131072);
$store = ['A' => [7 => $document]];
$base = ['id' => 'A', 'revision' => 7, 'digest' => hash('sha256', $document), 'n' => 0];
foreach (['full' => $base + ['body' => $document], 'ref' => $base] as $shape => $input) {
    $size = strlen(serialize($input));
    foreach (['sha256', 'xxh128'] as $algorithm) {
        measure("$shape-$size-$algorithm", static fn () => hash($algorithm, serialize($input)), $times);
    }
    foreach ([5, 1] as $count) {
        $stages = [];
        for ($i = 0; $i < $count; ++$i) {
            $stages[] = Stage::data("step-$i", static function (array $data) use ($count): array {
                for ($j = 0; $j < 5 / $count; ++$j) {
                    ++$data['n'];
                }

                return $data;
            });
        }
        $pipeline = new StatePipeline($stages);
        foreach (['all' => RetentionPolicy::full(), 'two' => RetentionPolicy::bounded(2), 'none' => RetentionPolicy::disabled()] as $mode => $policy) {
            $kept = min($count, ['all' => 5, 'two' => 2, 'none' => 0][$mode]);
            $run = static function () use ($input, $pipeline, $policy, $store, $document, $count, $kept): void {
                $result = $pipeline->run(PayloadState::create($input, $policy))->state;
                $data = $result->data;
                $body = $data['body'] ?? $store[$data['id']][$data['revision']];
                verify(hash_equals($data['digest'], hash('sha256', $body)), 'Wrong document');
                verify($body === $document && $data['n'] === 5 && !$result->hasErrors(), 'Different outcome');
                verify($result->version === $count + 1 && count($result->history) === $kept, 'Wrong history');
                verify($result->hasIntactHistory(), 'Corrupt history');
            };
            measure("$shape-$count-$mode", $run, $times);
        }
    }
}
