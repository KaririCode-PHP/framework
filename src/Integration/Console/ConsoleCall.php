<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Console;

use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\Output;

// ── Integration: ConsoleCall ─────────────────────────────────────────
// The native request of a flow served as a console command.
// ─────────────────────────────────────────────────────────────────────

/**
 * What FlowCommand hands to its FlowEdge for one run of the command: the
 * parsed input and the output of kariricode/console. The edge's decode
 * closure reads the arguments and options from it, and its encode closure
 * writes to its output (ADR-016, ADR-022).
 *
 * Preconditions: the console application parsed the input against the
 * command's definition before execute().
 *
 * Thread-safety: immutable; one call per run of the command.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Console\Core\ConcreteInputDefinition;
 * use KaririCode\Console\Core\Input\ArrayInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\ValueObject\ArgumentDescriptor;
 * use KaririCode\Framework\Integration\Console\ConsoleCall;
 *
 * $input = new ArrayInput(['file' => 'orders.csv']);
 * $definition = new ConcreteInputDefinition();
 * $definition->addArgument(new ArgumentDescriptor('file', 'The CSV file.'));
 * $input->parse($definition);
 *
 * $decode = static fn(ConsoleCall $call): array => ['file' => $call->input->getArgument('file')];
 *
 * assert($decode(new ConsoleCall($input, new BufferedOutput())) === ['file' => 'orders.csv']);
 * ```
 *
 * References: ADR-016, ADR-022.
 *
 * @see https://github.com/KaririCode-PHP/console
 *
 * @api
 */
final readonly class ConsoleCall
{
    public function __construct(
        public Input $input,
        public Output $output,
    ) {}
}
