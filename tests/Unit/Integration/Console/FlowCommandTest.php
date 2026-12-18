<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Console;

use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\ConcreteInputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\NotAnExitCodeException;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Tests\Support\RecordingObservability;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\RecordingOutput;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A flow served as a command of the released kariricode/console 6, run by
 * its own Application (ADR-022).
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

    #[Test]
    public function aRejectedInputWritesEachErrorEscapedAndExitsWithDataError(): void
    {
        $result = self::application(self::command())->run('users:sign-up', new ArrayInput(['email' => 'nope', 'name' => ' ']), $output = new RecordingOutput());

        self::assertSame(ExitCode::DataError, $result->exitCode);
        self::assertSame(
            ['<error>✗ email: The email must be a \\<valid> email address.</error>', '<error>✗ name: The name is required.</error>'],
            $output->lines,
            'a "<" in a message cannot open a style',
        );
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
