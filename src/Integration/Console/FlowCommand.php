<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Console;

use Closure;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\NotAnExitCodeException;
use Override;

// ── Integration: FlowCommand ─────────────────────────────────────────
// A kariricode/console command that runs a flow through its FlowEdge.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves a FlowEdge as a command of kariricode/console 6 or 7 (ADR-022): the
 * console application parses the input against the definition the
 * configure closure declares, execute() hands a ConsoleCall to the edge,
 * and the edge's encoder answers with the ExitCode. report() is the
 * encoder most commands need: a completed run exits 0, and a rejected one
 * writes each error of the preparation, escaped for the console's markup,
 * and exits 65 (EX_DATAERR), which the console passes on under either
 * ExitCodePolicy (kariricode/console ADR-017). What a stage throws reaches
 * the console's Application, whose policy gives the exit code.
 *
 * Preconditions: the edge's decode closure takes a ConsoleCall, and its
 * encode closure returns an ExitCode; any other answer is the
 * application's defect, 9370.
 *
 * Thread-safety: immutable; the console application runs one command at
 * a time, and the edge holds no per-run state.
 *
 * Side effects: what the flow does, and the lines the encoder writes.
 *
 * Example:
 *
 *     $application->add(new FlowCommand(
 *         name: 'orders:import',
 *         description: 'Imports the orders of a CSV file.',
 *         edge: new FlowEdge(
 *             flow: $importFlow,
 *             decode: static fn(ConsoleCall $call): array => ['file' => $call->input->getArgument('file')],
 *             encode: FlowCommand::report(...),
 *         ),
 *         configure: static fn(InputDefinition $definition) => $definition->addArgument(new ArgumentDescriptor(name: 'file', description: 'The CSV file.')),
 *     ));
 *
 * References: ADR-016, ADR-021, ADR-022; kariricode/console ADR-017;
 * sysexits(3), EX_DATAERR.
 *
 * @see https://github.com/KaririCode-PHP/console
 *
 * @api
 */
final readonly class FlowCommand implements Command
{
    /**
     * @param FlowEdge<ConsoleCall>                  $edge      the flow, decoding the call and encoding the exit code
     * @param (Closure(InputDefinition): void)|null $configure declares the command's arguments and options
     */
    public function __construct(
        public string $name,
        public string $description,
        public FlowEdge $edge,
        public ?Closure $configure = null,
    ) {}

    #[Override]
    public function configure(InputDefinition $definition): void
    {
        if ($this->configure !== null) {
            ($this->configure)($definition);
        }
    }

    /** @throws NotAnExitCodeException 9370 when the edge's encoder answers with something other than an ExitCode */
    #[Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        return self::exitCode($this->edge->handle(new ConsoleCall(input: $input, output: $output)));
    }

    /**
     * The encoder of a command: 0 for a completed run; for a rejected one,
     * each error of the preparation on a line of its own, escaped, and 65.
     */
    public static function report(FlowResult $result, ConsoleCall $call): ExitCode
    {
        if (!$result->isRejected()) {
            return ExitCode::Success;
        }

        foreach ($result->errors as $error) {
            $call->output->writeln('<error>✗ ' . AnsiFormatter::escape($error->field . ': ' . $error->message) . '</error>');
        }

        return ExitCode::DataError;
    }

    /** @throws NotAnExitCodeException 9370 for an answer that is no ExitCode */
    private static function exitCode(mixed $answer): ExitCode
    {
        return $answer instanceof ExitCode ? $answer : throw NotAnExitCodeException::fromEncoder(get_debug_type($answer));
    }
}
