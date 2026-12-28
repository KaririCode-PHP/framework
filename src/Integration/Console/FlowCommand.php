<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Console;

use Closure;
use Exception;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\ExitCodePolicy;
use KaririCode\Console\Enum\Verbosity;
use KaririCode\Console\Exception\ConsoleException;
use KaririCode\Exception\Failure;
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
 * ExitCodePolicy (kariricode/console ADR-017).
 *
 * What the edge refuses, an exception whose family is the caller's fault
 * (ADR-026), is an answer too: its message on one line of the error
 * output, and the sysexits(3) code of its family under either policy, 66
 * (EX_NOINPUT) for a NotFound (ADR-027). The class and the place it came
 * from show at -v, its trace at -vvv. A failure, and any exception of the
 * console's own, reaches the console's Application, whose policy gives the
 * exit code.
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
 * ```php
 * use KaririCode\Console\Contract\InputDefinition;
 * use KaririCode\Console\Core\ConcreteInputDefinition;
 * use KaririCode\Console\Core\Input\ArrayInput;
 * use KaririCode\Console\Core\Output\BufferedOutput;
 * use KaririCode\Console\Enum\ExitCode;
 * use KaririCode\Console\ValueObject\ArgumentDescriptor;
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowEdge;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Integration\Console\ConsoleCall;
 * use KaririCode\Framework\Integration\Console\FlowCommand;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 * $command = new FlowCommand(
 *     name: 'orders:place',
 *     description: 'Places an order.',
 *     edge: new FlowEdge(
 *         flow: $flow,
 *         decode: static fn(ConsoleCall $call): array
 *             => ['quantity' => (int) $call->input->getArgument('quantity')],
 *         encode: FlowCommand::report(...),
 *     ),
 *     configure: static fn(InputDefinition $definition)
 *         => $definition->addArgument(new ArgumentDescriptor('quantity', 'How many.')),
 * );
 * $definition = new ConcreteInputDefinition();
 * $command->configure($definition);
 * $input = new ArrayInput(['quantity' => '0']);
 * $input->parse($definition);
 * $output = new BufferedOutput();
 *
 * assert($command->execute($input, $output) === ExitCode::DataError);
 * assert(str_contains($output->fetch(), 'quantity: Order at least one.'));
 * ```
 *
 * References: ADR-016, ADR-021, ADR-022, ADR-026, ADR-027;
 * kariricode/console ADR-017; sysexits(3).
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

    /**
     * @throws NotAnExitCodeException 9370 when the edge's encoder answers with something other than an ExitCode
     * @throws Exception              what the edge throws, unless it is a refusal
     */
    #[Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        try {
            return self::exitCode($this->edge->handle(new ConsoleCall(input: $input, output: $output)));
        } catch (Exception $error) {
            $failure = Failure::of($error);

            // The console words its own failures and tells a usage error by its class.
            if ($error instanceof ConsoleException || !$failure->category->isClientFault()) {
                throw $error;
            }

            return self::refuse(refusal: $error, failure: $failure, errors: $output->errorOutput);
        }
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
            $call->output->writeln('<e>✗ ' . AnsiFormatter::escape($error->field . ': ' . $error->message) . '</e>');
        }

        return ExitCode::DataError;
    }

    /** Writes a refusal as an answer of the command, and gives the code of its family. */
    private static function refuse(Exception $refusal, Failure $failure, Output $errors): ExitCode
    {
        $message = $refusal->getMessage() === '' ? $failure->message : $refusal->getMessage();

        $errors->writeln('<e>✗ ' . AnsiFormatter::escape($message) . '</e>');
        $errors->writeln(AnsiFormatter::escape($refusal::class . ' at ' . $refusal->getFile() . ':' . $refusal->getLine()), Verbosity::Verbose);
        $errors->writeln(AnsiFormatter::escape($refusal->getTraceAsString()), Verbosity::Debug);

        return ExitCodePolicy::Sysexits->forFailure($refusal);
    }

    /** @throws NotAnExitCodeException 9370 for an answer that is no ExitCode */
    private static function exitCode(mixed $answer): ExitCode
    {
        return $answer instanceof ExitCode ? $answer : throw NotAnExitCodeException::fromEncoder(get_debug_type($answer));
    }
}
