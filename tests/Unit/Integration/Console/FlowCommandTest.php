<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Console;

use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\ConcreteInputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Enum\ExitCodePolicy;
use KaririCode\Console\Enum\Verbosity;
use KaririCode\Console\Exception\UnknownOptionException;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\NotAnExitCodeException;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Tests\Support\FailingFlow;
use KaririCode\Framework\Tests\Support\MissingService;
use KaririCode\Framework\Tests\Support\RecordingObservability;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\RecordingOutput;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * A flow served as a command of the released kariricode/console 6 or 7,
 * run by its own Application (ADR-022, ADR-027).
 */
#[CoversClass(FlowCommand::class)]
#[CoversClass(ConsoleCall::class)]
#[CoversClass(NotAnExitCodeException::class)]
final class FlowCommandTest extends TestCase
{
    #[Test]
    public function aValidInputExitsZeroAndTheFlowRuns(): void
    {
        $seen = [];
        $command = self::command(observe: static function (FlowResult $result) use (&$seen): void {
            $data = $result->run?->state->data;
            $seen[] = $data instanceof SignUp ? $data->name : '';
        });

        $result = self::application($command)->run('users:sign-up', new ArrayInput(['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']), $output = new BufferedOutput());

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame(['Ana'], $seen);
        self::assertSame('', $output->fetch());
    }

    /** BufferedOutput formats what it receives, so this is the text the user reads, in a pipe and on a terminal. */
    #[Test]
    #[TestWith([false, "✗ email: The email must be a <valid> email address.\n✗ name: The name is required.\n"], 'in a pipe')]
    #[TestWith([true, "\e[37;41m✗ email: The email must be a <valid> email address.\e[0m\n\e[37;41m✗ name: The name is required.\e[0m\n"], 'on a terminal')]
    public function aRejectedInputPrintsEachErrorAndExitsWithDataError(bool $decorated, string $expected): void
    {
        $result = self::application(self::command())->run('users:sign-up', new ArrayInput(['email' => 'nope', 'name' => ' ']), $output = new BufferedOutput(decorated: $decorated));

        self::assertSame(ExitCode::DataError, $result->exitCode);
        self::assertSame($expected, $output->fetch(), 'no tag is left as text, and a "<" in a message opens no style');
    }

    #[Test]
    #[TestWith([false, "✗ No service is bound as <info>.\n"], 'in a pipe')]
    #[TestWith([true, "\e[37;41m✗ No service is bound as <info>.\e[0m\n"], 'on a terminal')]
    public function aRefusalOfAStagePrintsItsMessageAndNoFailureOfTheCommand(bool $decorated, string $expected): void
    {
        $result = self::application(self::failing(new MissingService('<info>')))->run('orders:charge', new ArrayInput(), $output = new BufferedOutput(decorated: $decorated));

        self::assertSame(ExitCode::NoInput, $result->exitCode);
        self::assertSame($expected, $output->fetch());
    }

    #[Test]
    #[DataProvider('refusals')]
    public function eachFamilyOfRefusalExitsWithItsSysexitsCodeUnderEitherPolicy(\Exception $refusal, ExitCode $expected): void
    {
        foreach (ExitCodePolicy::cases() as $policy) {
            $application = ConsoleServiceProvider::buildApplication('test', '1.0.0', exitCodes: $policy)->add(self::failing($refusal));

            self::assertSame($expected, $application->run('orders:charge', new ArrayInput(), $output = new BufferedOutput())->exitCode, $policy->name);
            self::assertSame("✗ Refused.\n", $output->fetch());
        }
    }

    /** @return iterable<string, array{\Exception, ExitCode}> */
    public static function refusals(): iterable
    {
        yield 'Validation' => [new class ('Refused.') extends \DomainException implements Validation {}, ExitCode::DataError];
        yield 'Protocol' => [new class ('Refused.') extends \UnexpectedValueException implements Protocol {}, ExitCode::Usage];
        yield 'NotFound' => [new class ('Refused.') extends \OutOfBoundsException implements NotFound {}, ExitCode::NoInput];
        yield 'Unauthenticated' => [new class ('Refused.') extends \RuntimeException implements Unauthenticated {}, ExitCode::NoPermission];
        yield 'PermissionDenied' => [new class ('Refused.') extends \RuntimeException implements PermissionDenied {}, ExitCode::NoPermission];
        yield 'Conflict' => [new class ('Refused.') extends \RuntimeException implements Conflict {}, ExitCode::TempFail];
        yield 'ResourceExhausted' => [new class ('Refused.') extends \RuntimeException implements ResourceExhausted {
            public ?int $retryAfterSeconds = null;
        }, ExitCode::TempFail];
    }

    #[Test]
    public function aRefusalWithoutAMessagePrintsTheTextOfItsFamily(): void
    {
        $refusal = new class extends \OutOfBoundsException implements NotFound {};

        self::application(self::failing($refusal))->run('orders:charge', new ArrayInput(), $output = new BufferedOutput());

        self::assertSame("✗ The requested resource does not exist.\n", $output->fetch());
    }

    #[Test]
    public function aRefusalGoesToTheErrorOutput(): void
    {
        self::application(self::failing(new MissingService('charge')))->run('orders:charge', new ArrayInput(), $output = new RecordingOutput(errors: $errors = new BufferedOutput()));

        self::assertSame([], $output->lines);
        self::assertSame("✗ No service is bound as charge.\n", $errors->fetch());
    }

    #[Test]
    public function theOriginOfARefusalShowsWhenVerboseAndItsTraceWhenDebugging(): void
    {
        $refusal = new MissingService('charge');
        $origin = "✗ No service is bound as charge.\n" . MissingService::class . ' at ' . $refusal->getFile() . ':' . $refusal->getLine() . "\n";

        self::application(self::failing($refusal))->run('orders:charge', new ArrayInput(), $verbose = new BufferedOutput(Verbosity::Verbose));
        self::application(self::failing($refusal))->run('orders:charge', new ArrayInput(), $debug = new BufferedOutput(Verbosity::Debug));

        self::assertSame($origin, $verbose->fetch());
        self::assertSame($origin . $refusal->getTraceAsString() . "\n", $debug->fetch());
    }

    #[Group('fail-closed')]
    #[Test]
    #[TestWith([new \RuntimeException('Connection lost.')], 'a failure of the infrastructure')]
    #[TestWith([new \TypeError('A defect.')], 'an Error of PHP')]
    public function aFailureOfAStageStillReachesTheConsole(\Throwable $cause): void
    {
        $result = self::application(self::failing($cause))->run('orders:charge', new ArrayInput(), $output = new BufferedOutput());

        self::assertSame(ExitCode::Failure, $result->exitCode);
        self::assertStringStartsWith('[CN_9002] ', $output->fetch());
    }

    /** A Validation of the console's own, which its Application reports with the word typed and exits by its policy. */
    #[Group('fail-closed')]
    #[Test]
    public function aFailureOfTheConsoleItselfStillReachesTheConsole(): void
    {
        $result = self::application(self::failing(UnknownOptionException::notDefined('lod')))->run('orders:charge', new ArrayInput(), $output = new BufferedOutput());

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        self::assertStringStartsWith('"--lod": [CN_9011] ', $output->fetch());
    }

    #[Test]
    public function theDefinitionClosureDeclaresTheArguments(): void
    {
        $command = self::command();
        $definition = new ConcreteInputDefinition();
        $command->configure($definition);

        self::assertTrue($definition->hasArgument('email'));
        self::assertTrue($definition->hasArgument('name'));
        self::assertSame('users:sign-up', $command->name);
    }

    #[Test]
    public function aCommandWithoutADefinitionClosureDeclaresNothing(): void
    {
        $command = new FlowCommand(name: 'noop', description: 'Does nothing.', edge: self::edge(FlowCommand::report(...)));
        $definition = new ConcreteInputDefinition();
        $command->configure($definition);

        self::assertFalse($definition->hasArgument('email'));
    }

    #[Test]
    public function aCommandsRunsAreExportedThroughObservability(): void
    {
        $observability = new RecordingObservability();
        $command = new FlowCommand(
            name: 'users:sign-up',
            description: 'Signs a user up.',
            edge: new FlowEdge(
                flow: SignUpFlow::build(),
                decode: static fn(ConsoleCall $call): array => ['email' => $call->input->getArgument('email'), 'name' => $call->input->getArgument('name')],
                encode: FlowCommand::report(...),
                observe: (new FlowTelemetry($observability, 'users.sign-up'))(...),
            ),
            configure: self::arguments(...),
        );

        self::application($command)->run('users:sign-up', new ArrayInput(['email' => 'nope', 'name' => 'ana']), new RecordingOutput());

        self::assertSame(['increment', 'flow.runs', 1.0, ['flow' => 'users.sign-up', 'outcome' => 'rejected']], $observability->metrics[0]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function anEncoderThatAnswersNoExitCodeIsTheApplicationsDefect(): void
    {
        $command = new FlowCommand(name: 'users:sign-up', description: 'Signs a user up.', edge: self::edge(static fn(FlowResult $result): array => $result->errors));

        try {
            $command->execute(new ArrayInput(), new BufferedOutput());
            self::fail('Expected NotAnExitCodeException 9370');
        } catch (NotAnExitCodeException $e) {
            self::assertSame(FrameworkCode::NotAnExitCode, $e->errorCode);
            self::assertSame('array', $e->type);
            self::assertSame('[FW_9370] The encoder of a console edge answers with a KaririCode\\Console\\Enum\\ExitCode, not array.', $e->getMessage());
        }
    }

    private static function command(?\Closure $observe = null): FlowCommand
    {
        return new FlowCommand(
            name: 'users:sign-up',
            description: 'Signs a user up.',
            edge: self::edge(FlowCommand::report(...), $observe),
            configure: self::arguments(...),
        );
    }

    /** A command whose one stage throws `$cause`. */
    private static function failing(\Throwable $cause): FlowCommand
    {
        return new FlowCommand(
            name: 'orders:charge',
            description: 'Charges an order.',
            edge: new FlowEdge(flow: FailingFlow::throwing($cause), decode: static fn(ConsoleCall $call): array => [], encode: FlowCommand::report(...)),
        );
    }

    private static function arguments(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(name: 'email', description: 'The email.'));
        $definition->addArgument(new ArgumentDescriptor(name: 'name', description: 'The name.'));
    }

    /** @return FlowEdge<ConsoleCall> */
    private static function edge(\Closure $encode, ?\Closure $observe = null): FlowEdge
    {
        return new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(ConsoleCall $call): array => ['email' => $call->input->getArgument('email'), 'name' => $call->input->getArgument('name')],
            encode: $encode,
            observe: $observe,
        );
    }

    private static function application(FlowCommand $command): \KaririCode\Console\Core\Application
    {
        return ConsoleServiceProvider::buildApplication('test', '1.0.0')->add($command);
    }
}
