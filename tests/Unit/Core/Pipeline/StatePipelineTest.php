<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Pipeline;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Pipeline\ErrorAction;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StageRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\ProcessingError;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\StageFailedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(StatePipeline::class)]
#[CoversClass(Stage::class)]
#[CoversClass(PipelineRun::class)]
#[CoversClass(StageRun::class)]
final class StatePipelineTest extends TestCase
{
    private const int FIVE_SECONDS = 5_000_000_000;

    // ── Order and state ──────────────────────────────────────────────────

    #[Test]
    public function stagesRunInTheOrderListedOverTheStateTheOneBeforeReturned(): void
    {
        $pipeline = new StatePipeline([
            Stage::data('double', static fn(int $n): int => $n * 2),
            Stage::data('increment', static fn(int $n): int => $n + 1),
            Stage::state('tag', static fn(PayloadState $state): PayloadState => $state->transform(static fn(int $n): string => "n={$n}")),
        ]);

        $run = $pipeline->run(PayloadState::create(data: 5));

        self::assertSame('n=11', $run->state->data);
        self::assertSame(4, $run->state->version);
        self::assertSame(['double', 'increment', 'tag'], array_map(static fn(StageRun $stage): string => $stage->stage, $run->stages));
        self::assertSame([StageOutcome::Succeeded, StageOutcome::Succeeded, StageOutcome::Succeeded], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $run->stages));
        self::assertSame(ErrorStrategy::FailFast, $pipeline->strategy);
        self::assertSame([], $pipeline->skipped);
    }

    #[Test]
    public function anEmptyPipelineReturnsTheStateItWasGiven(): void
    {
        $state = PayloadState::create(data: 1);
        $run = (new StatePipeline([]))->run($state);

        self::assertSame($state, $run->state);
        self::assertSame([], $run->stages);
    }

    #[Test]
    public function aPipelineOfPureStagesIsDeterministic(): void
    {
        $pipeline = new StatePipeline([Stage::data('square', static fn(int $n): int => $n * $n), Stage::data('negate', static fn(int $n): int => -$n)]);
        $state = PayloadState::create(data: 7);

        $first = $pipeline->run($state)->state;
        $second = $pipeline->run($state)->state;

        self::assertSame(-49, $first->data);
        self::assertSame([$first->data, $first->hash, $first->version], [$second->data, $second->hash, $second->version]);
    }

    #[Test]
    public function durationsAreMeasuredInNanoseconds(): void
    {
        $run = (new StatePipeline([Stage::data('sleep', static function (int $n): int {
            usleep(2000);

            return $n;
        })]))->run(PayloadState::create(data: 1));

        self::assertGreaterThanOrEqual(2_000_000, $run->stages[0]->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->stages[0]->durationNs);
        self::assertGreaterThanOrEqual($run->stages[0]->durationNs, $run->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->durationNs);
    }

    // ── Error strategies ─────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function failFastHaltsAtTheFirstFailureWithTheErrorInTheState(): void
    {
        $cause = new \RuntimeException('declined', 402);
        $ran = new \ArrayObject();
        $pipeline = new StatePipeline([
            Stage::data('total', static fn(int $n): int => $n + 1),
            Stage::state('payment', static fn(PayloadState $state): PayloadState => throw $cause),
            Stage::state('receipt', static function (PayloadState $state) use ($ran): PayloadState {
                $ran->append('receipt');

                return $state;
            }),
        ]);

        try {
            $pipeline->run(PayloadState::create(data: 1));
            self::fail('The pipeline did not halt.');
        } catch (StageFailedException $error) {
            self::assertSame(FrameworkCode::StageFailed, $error->errorCode);
            self::assertSame('[FW_9343] The stage "payment" failed and the pipeline halted; the error is the last one of the state.', $error->getMessage());
            self::assertSame($cause, $error->getPrevious());
            self::assertNotNull($error->state);
            self::assertSame(2, $error->state->data);
            self::assertSame(2, $error->state->version);
            self::assertCount(1, $error->state->errors);
            self::assertSame(['payment', \RuntimeException::class, 402, 'declined'], [$error->state->errors[0]->stage, $error->state->errors[0]->type, $error->state->errors[0]->code, $error->state->errors[0]->message]);
            self::assertStringNotContainsString('declined', $error->getMessage());
        }

        self::assertSame([], $ran->getArrayCopy());
    }

    /** @return iterable<string, array{\Exception, bool}> the exception, and whether it is the caller's fault */
    public static function families(): iterable
    {
        yield 'validation' => [new class ('x') extends \RuntimeException implements Validation {}, true];
        yield 'protocol' => [new class ('x') extends \RuntimeException implements Protocol {}, true];
        yield 'not found' => [new class ('x') extends \RuntimeException implements NotFound {}, true];
        yield 'unauthenticated' => [new class ('x') extends \RuntimeException implements Unauthenticated {}, true];
        yield 'permission denied' => [new class ('x') extends \RuntimeException implements PermissionDenied {}, true];
        yield 'conflict' => [new class ('x') extends \RuntimeException implements Conflict {}, true];
        yield 'runtime' => [new class ('x') extends \RuntimeException implements Runtime {}, false];
        yield 'configuration' => [new class ('x') extends \RuntimeException implements Configuration {}, false];
        yield 'deadline exceeded' => [new class ('x') extends \RuntimeException implements DeadlineExceeded {}, false];
        yield 'none' => [new \DomainException('x'), false];
    }

    #[Test]
    #[DataProvider('families')]
    #[Group('fail-closed')]
    public function aRefusalHaltsTheRunAsItWasThrownAndAFailureInside9343(\Exception $thrown, bool $refusal): void
    {
        $stages = [Stage::data('reserve', static fn(int $n): int => throw $thrown), Stage::data('never', static fn(int $n): int => $n)];

        foreach ([new StatePipeline($stages), new StatePipeline(stages: $stages, strategy: ErrorStrategy::Custom, handler: static fn(): ErrorAction => ErrorAction::Halt)] as $pipeline) {
            try {
                $pipeline->run(PayloadState::create(data: 1));
                self::fail('The pipeline did not halt.');
            } catch (\Exception $error) {
                self::assertSame($thrown, $refusal ? $error : $error->getPrevious());
                self::assertSame($refusal, !$error instanceof StageFailedException);
                self::assertSame(Category::of($refusal ? $thrown : $error), Failure::of($error)->category);
            }
        }

        $run = (new StatePipeline(stages: $stages, strategy: ErrorStrategy::Accumulate))->run(PayloadState::create(data: 1));
        self::assertSame(['x'], array_map(static fn(ProcessingError $kept): string => $kept->message, $run->state->errors), 'Accumulate keeps a refusal like any error');
    }

    #[Test]
    public function accumulateKeepsEveryErrorAndRunsTheNextStage(): void
    {
        $pipeline = new StatePipeline(stages: [
            Stage::state('first', static fn(PayloadState $state): PayloadState => throw new \RuntimeException('one')),
            Stage::data('increment', static fn(int $n): int => $n + 1),
            Stage::state('second', static fn(PayloadState $state): PayloadState => throw new \DomainException('two')),
        ], strategy: ErrorStrategy::Accumulate);

        $run = $pipeline->run(PayloadState::create(data: 1));

        self::assertSame(2, $run->state->data);
        self::assertSame(['one', 'two'], array_map(static fn(ProcessingError $error): string => $error->message, $run->state->errors));
        self::assertSame(['first', 'second'], array_map(static fn(ProcessingError $error): string => $error->stage, $run->state->errors));
        self::assertSame([StageOutcome::Failed, StageOutcome::Succeeded, StageOutcome::Failed], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $run->stages));
        self::assertLessThan(self::FIVE_SECONDS, $run->stages[0]->durationNs);
        self::assertGreaterThanOrEqual(0, $run->stages[0]->durationNs);
    }

    /** @param list<string> $messages */
    #[Test]
    #[DataProvider('customDecisions')]
    public function customAsksTheHandlerForEachError(ErrorAction $action, array $messages): void
    {
        $seen = new \ArrayObject();
        $pipeline = new StatePipeline(
            stages: [
                Stage::state('flaky', static fn(PayloadState $state): PayloadState => throw new \RuntimeException('flaky')),
                Stage::data('increment', static fn(int $n): int => $n + 1),
            ],
            strategy: ErrorStrategy::Custom,
            handler: static function (ProcessingError $error) use ($seen, $action): ErrorAction {
                $seen->append($error->stage);

                return $action;
            },
        );

        $run = $pipeline->run(PayloadState::create(data: 1));

        self::assertSame(['flaky'], $seen->getArrayCopy());
        self::assertSame(2, $run->state->data);
        self::assertSame($messages, array_map(static fn(ProcessingError $error): string => $error->message, $run->state->errors));
        self::assertSame(StageOutcome::Failed, $run->stages[0]->outcome);
        self::assertSame(ErrorStrategy::Custom, $pipeline->strategy);
    }

    /** @return iterable<string, array{ErrorAction, list<string>}> */
    public static function customDecisions(): iterable
    {
        yield 'continue keeps the error' => [ErrorAction::Continue, ['flaky']];
        yield 'skip leaves it out' => [ErrorAction::Skip, []];
    }

    #[Test]
    #[Group('fail-closed')]
    public function customHaltStopsThePipeline(): void
    {
        $pipeline = new StatePipeline(
            stages: [Stage::state('flaky', static fn(PayloadState $state): PayloadState => throw new \RuntimeException('flaky'))],
            strategy: ErrorStrategy::Custom,
            handler: static fn(ProcessingError $error): ErrorAction => ErrorAction::Halt,
        );

        try {
            $pipeline->run(PayloadState::create(data: 1));
            self::fail('The pipeline did not halt.');
        } catch (StageFailedException $error) {
            self::assertSame(FrameworkCode::StageFailed, $error->errorCode);
            self::assertSame('flaky', $error->state?->errors[0]->message);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorIsADefectAndReachesTheCallerUnderEveryStrategy(): void
    {
        $pipeline = new StatePipeline(
            stages: [Stage::state('broken', static fn(PayloadState $state): PayloadState => throw new \TypeError('defect'))],
            strategy: ErrorStrategy::Accumulate,
        );

        try {
            $pipeline->run(PayloadState::create(data: 1));
            self::fail('The defect was swallowed.');
        } catch (\Throwable $error) {
            self::assertInstanceOf(\TypeError::class, $error);
            self::assertSame('defect', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStageThatReturnsNoStateIsRefused(): void
    {
        $pipeline = new StatePipeline(stages: [Stage::state('forgot-return', static fn(PayloadState $state): ?PayloadState => null)], strategy: ErrorStrategy::Accumulate);

        try {
            $pipeline->run(PayloadState::create(data: 1));
            self::fail('A null was taken for a state.');
        } catch (FlowException $error) {
            self::assertSame(FrameworkCode::NotAState, $error->errorCode);
            self::assertSame('[FW_9344] The stage "forgot-return" returned null, not a KaririCode\Framework\Core\State\PayloadState.', $error->getMessage());
        }
    }

    // ── Configuration ────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aStageListedTwiceIsRefused(): void
    {
        try {
            new StatePipeline([Stage::data('total', static fn(int $n): int => $n), Stage::data('total', static fn(int $n): int => $n)]);
            self::fail('The duplicate was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::DuplicateStage, $error->errorCode);
            self::assertStringContainsString('"total" is listed twice', $error->getMessage());
        }
    }

    #[Test]
    #[DataProvider('mismatchedHandlers')]
    #[Group('fail-closed')]
    public function aHandlerGoesWithTheCustomStrategyOnly(ErrorStrategy $strategy, bool $withHandler): void
    {
        try {
            new StatePipeline(stages: [], strategy: $strategy, handler: $withHandler ? static fn(ProcessingError $error): ErrorAction => ErrorAction::Skip : null);
            self::fail('The handler and the strategy did not match, and the pipeline was built.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::ErrorHandlerMismatch, $error->errorCode);
        }
    }

    /** @return iterable<string, array{ErrorStrategy, bool}> */
    public static function mismatchedHandlers(): iterable
    {
        yield 'custom without a handler' => [ErrorStrategy::Custom, false];
        yield 'fail fast with a handler' => [ErrorStrategy::FailFast, true];
        yield 'accumulate with a handler' => [ErrorStrategy::Accumulate, true];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    #[Group('fail-closed')]
    public function aStageNameOutsideTheAlphabetIsRefused(string $name): void
    {
        try {
            Stage::data($name, static fn(mixed $data): mixed => $data);
            self::fail('The name was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidStageName, $error->errorCode);
        }

        try {
            Stage::state($name, static fn(PayloadState $state): PayloadState => $state);
            self::fail('The name was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidStageName, $error->errorCode);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function invalidNames(): iterable
    {
        yield 'empty' => [''];
        yield 'upper case' => ['Total'];
        yield 'a space' => ['grand total'];
        yield 'a leading dot' => ['.total'];
        yield 'a trailing newline' => ["total\n"];
        yield 'sixty-five characters' => [str_repeat('a', 65)];
    }

    #[Test]
    public function namesUpToSixtyFourCharactersOfTheAlphabetAreAccepted(): void
    {
        foreach (['a', '9', 'order.total_v2-final', str_repeat('a', 64)] as $name) {
            self::assertSame($name, Stage::data($name, static fn(mixed $data): mixed => $data)->name);
        }
    }

    // ── Skipping ─────────────────────────────────────────────────────────

    #[Test]
    public function aSkippedStageDoesNotRunAndTakesNoTime(): void
    {
        $pipeline = new StatePipeline([
            Stage::data('increment', static fn(int $n): int => $n + 1),
            Stage::data('analytics', static fn(int $n): int => $n * 100),
        ]);
        $skipping = $pipeline->skipping('analytics');

        $run = $skipping->run(PayloadState::create(data: 1));

        self::assertSame(2, $run->state->data);
        self::assertSame(['analytics'], $skipping->skipped);
        self::assertSame([], $pipeline->skipped);
        self::assertSame(StageOutcome::Skipped, $run->stages[1]->outcome);
        self::assertSame(0, $run->stages[1]->durationNs);
        self::assertSame(['analytics'], $skipping->skipping('analytics')->skipped);
        self::assertSame(200, $pipeline->run(PayloadState::create(data: 1))->state->data);
    }

    #[Test]
    public function skippedStagesAccumulateAndEachIsListedOnce(): void
    {
        $stages = [
            Stage::data('increment', static fn(int $n): int => $n + 1),
            Stage::data('double', static fn(int $n): int => $n * 2),
            Stage::data('analytics', static fn(int $n): int => $n * 100),
        ];

        $skipping = (new StatePipeline($stages))->skipping('double')->skipping('analytics');

        self::assertSame(['double', 'analytics'], $skipping->skipped);
        self::assertSame(2, $skipping->run(PayloadState::create(data: 1))->state->data);
        self::assertSame(['double', 'analytics'], $skipping->skipping('double')->skipped);
        self::assertSame(['double', 'analytics'], (new StatePipeline(stages: $stages, skipped: ['double', 'analytics']))->skipped);
        self::assertSame(['double', 'analytics'], (new StatePipeline(stages: $stages, skipped: ['double', 'double', 'analytics']))->skipped);
    }

    #[Test]
    public function skippingKeepsTheStrategyAndTheHandler(): void
    {
        $handler = static fn(ProcessingError $error): ErrorAction => ErrorAction::Skip;
        $pipeline = (new StatePipeline(
            stages: [Stage::state('flaky', static fn(PayloadState $state): PayloadState => throw new \RuntimeException('x')), Stage::data('other', static fn(mixed $d): mixed => $d)],
            strategy: ErrorStrategy::Custom,
            handler: $handler,
        ))->skipping('other');

        self::assertSame(ErrorStrategy::Custom, $pipeline->strategy);
        self::assertSame($handler, $pipeline->decide);
        self::assertSame([], $pipeline->run(PayloadState::create(data: 1))->state->errors);
        self::assertSame(ErrorStrategy::Accumulate, (new StatePipeline(stages: [Stage::data('other', static fn(mixed $d): mixed => $d)], strategy: ErrorStrategy::Accumulate))->skipping('other')->strategy);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStageThePipelineDoesNotHaveCannotBeSkipped(): void
    {
        try {
            (new StatePipeline([Stage::data('total', static fn(mixed $d): mixed => $d)]))->skipping('totl');
            self::fail('An unknown stage was skipped.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::UnknownStage, $error->errorCode);
            self::assertSame('[FW_9345] The pipeline has no stage "totl" to skip.', $error->getMessage());
        }
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    #[Test]
    public function aRunAnswersTheMetricsOfArfa(): void
    {
        $run = new PipelineRun(
            state: PayloadState::create(data: 1)->transform(static fn(int $n): int => 2)->withError(new ProcessingError(stage: 'b', type: 'T', code: 0, message: 'm')),
            stages: [
                new StageRun(stage: 'a', outcome: StageOutcome::Succeeded, durationNs: 2_500_000),
                new StageRun(stage: 'b', outcome: StageOutcome::Failed, durationNs: 1_000_000),
                new StageRun(stage: 'c.d', outcome: StageOutcome::Skipped, durationNs: 0),
            ],
            durationNs: 4_000_000,
        );

        self::assertSame(4.0, $run->durationMs());
        self::assertSame(4.0, $run->metric('pipeline.duration'));
        self::assertSame(2.0, $run->metric('pipeline.state.version'));
        self::assertSame(1.0, $run->metric('pipeline.errors.count'));
        self::assertSame(2.5, $run->metric('processor.a.duration'));
        self::assertSame(1.0, $run->metric('processor.a.success'));
        self::assertSame(0.0, $run->metric('processor.a.failure'));
        self::assertSame(1.0, $run->metric('processor.b.duration'));
        self::assertSame(0.0, $run->metric('processor.b.success'));
        self::assertSame(1.0, $run->metric('processor.b.failure'));
        self::assertNull($run->metric('processor.c.d.duration'));
        self::assertNull($run->metric('processor.missing.duration'));
        self::assertNull($run->metric('processor.a.latency'));
        self::assertNull($run->metric('pipeline.memory'));
        self::assertNull($run->metric('processor.a.duration '));
        self::assertSame(2.5, $run->stages[0]->durationMs());
    }
}
