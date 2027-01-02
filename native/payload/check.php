<?php

declare(strict_types=1);

use KaririCode\Native\PayloadScannerV1;

if (!extension_loaded('kariricode_payload')) {
    throw new RuntimeException('Native scanner required.');
}

function check(array $input, bool $plain): void
{
    if (PayloadScannerV1::accepts($input) !== $plain) {
        throw new RuntimeException('Admission mismatch at line ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    }
}

check([], true);
check([null, false, true, -1, INF, NAN, "\0", ['a' => 'b']], true);
check([new stdClass()], false);
check([[STDOUT]], false);
$closed = fopen('php://memory', 'r');
fclose($closed);
check([$closed], false);
$cycle = [];
$cycle['self'] = &$cycle;
check($cycle, false);
unset($cycle['self'], $cycle);
$tree = [];
for ($depth = 1; $depth <= 65; ++$depth) {
    check($tree, $depth <= 64);
    $tree = [$tree];
}
// Count every visit to a shared subtree. 1000 * (999 + 1) slots.
$wide = array_fill(0, 1000, array_fill(0, 999, 1));
check($wide, true);
check([$wide], false);

for ($i = 0; $i < 1000; ++$i) {
    $n = $i;
    $row = ['first' => $i, 9 => 1];
    unset($row[9]);
    check([$row], true);
    $row['first'] = &$n;
    check([$row], false);
    check([&$row], false);
    $n = -1;
    $row[] = $i;
    if ($row['first'] !== -1 || array_key_last($row) !== 10) {
        throw new RuntimeException('Scanner mutated its input.');
    }
    unset($row, $n);
}
echo "Native scanner checks passed\n";
