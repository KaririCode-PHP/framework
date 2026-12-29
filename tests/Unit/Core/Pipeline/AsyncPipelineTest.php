<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Pipeline;

use ArrayObject;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Framework\Core\Pipeline\AsyncPipeline;
use KaririCode\Framework\Core\Pipeline\ErrorAction;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StageRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\ProcessingError;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Tests\Support\Outcome;
use KaririCode\Framework\Tests\Support\QueuedPromiseFactory;
use KaririCode\Framework\Tests\Support\TaskQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Algorithm 2 of ARFA 1.3 §4.3.2 on kariricode/contract's promise port,
 * run on a TaskQueue: the stages, the strategies and the measurements of
 * StatePipeline, on a chain (ADR-018).
 */
#[CoversClass(AsyncPipeline::class)]
#[CoversClass(StatePipeline::class)]
#[CoversClass(PipelineRun::class)]
#[CoversClass(StageRun::class)]
final class AsyncPipelineTest extends TestCase
{
    private const int FIVE_SECONDS = 5_000_000_000;

    private TaskQueue $tasks;

    private QueuedPromiseFactory $promises;

    /** @var ArrayObject<int, string> */
    private ArrayObject $ran;

    #[\Override]
    protected function setUp(): void
    {
        $this->tasks = new TaskQueue();
        $this->promises = new QueuedPromiseFactory($this->tasks);
        $this->ran = new ArrayObject();
    }

    // ── Order and state ──────────────────────────────────────────────────

    #[Test]
    public function stagesChainInOrderAndEachMayAnswerWithAPromise(): void
    {
        $promises = $this->promises;
        $statePipeline = new StatePipeline([
            Stage::data('double', static fn(int $n): int => $n * 2),
            Stage::state('increment', static fn(PayloadState $state): mixed => $promises->resolved($state->transform(static fn(int $n): int => $n + 1))),
            Stage::state('tag', static fn(PayloadState $state): PayloadState => $state->transform(static fn(int $n): string => "n={$n}")),
        ]);
        $pipeline = new AsyncPipeline(pipeline: $statePipeline, promises: $promises);

        $outcome = Outcome::of($pipeline->run(PayloadState::create(data: 5)));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame('n=11', $run->state->data);
        self::assertSame(4, $run->state->version);
        self::assertSame(['double', 'increment', 'tag'], array_map(static fn(StageRun $stage): string => $stage->stage, $run->stages));
        self::assertSame([StageOutcome::Succeeded, StageOutcome::Succeeded, StageOutcome::Succeeded], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $run->stages));
        self::assertSame($statePipeline, $pipeline->pipeline);
        self::assertSame($promises, $pipeline->promises);
    }

    #[Test]
    public function runReturnsBeforeTheFirstStageRuns(): void
    {
        $outcome = Outcome::of($this->pipeline([$this->recording('first'), $this->recording('second')])->run(PayloadState::create(data: 1)));

        self::assertSame([], $this->ran->getArrayCopy());
        self::assertFalse($outcome->settled);

        $this->tasks->run();

        self::assertSame(['first', 'second'], $this->ran->getArrayCopy());
        self::assertSame(1, self::fulfilled($outcome)->state->data);
    }

    #[Test]
    public function aStageWhosePromiseIsPendingHoldsTheChainUntilItSettles(): void
    {
        $pending = $this->promises->pending();
        $pipeline = $this->pipeline([
            Stage::state('lookup', static fn(PayloadState $state): mixed => $pending),
            $this->recording('after'),
        ]);

        $outcome = Outcome::of($pipeline->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        self::assertFalse($outcome->settled);
        self::assertSame([], $this->ran->getArrayCopy());

        $pending->resolve(PayloadState::create(data: 42));
        $this->tasks->run();

        self::assertSame(['after'], $this->ran->getArrayCopy());
        self::assertSame(42, self::fulfilled($outcome)->state->data);
    }

    #[Test]
    public function anEmptyPipelineFulfillsWithTheStateItWasGivenAndNoTime(): void
    {
        $state = PayloadState::create(data: 1);
        $outcome = Outcome::of($this->pipeline([])->run($state));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame($state, $run->state);
        self::assertSame([], $run->stages);
        self::assertSame(0, $run->durationNs);
    }

    #[Test]
    public function onePipelineRunsManyStatesAtOnceEachOnItsOwnChain(): void
    {
        $ran = $this->ran;
        $stage = static fn(string $name): Stage => Stage::state($name, static function (PayloadState $state) use ($ran, $name): PayloadState {
            $ran->append(sprintf('%s:%s', is_string($state->data) ? $state->data : '?', $name));

            return $state;
        });
        $pipeline = $this->pipeline([$stage('first'), $stage('second')]);

        $first = Outcome::of($pipeline->run(PayloadState::create(data: 'a')));
        $second = Outcome::of($pipeline->run(PayloadState::create(data: 'b')));
        $this->tasks->run();

        self::assertSame(['a:first', 'b:first', 'a:second', 'b:second'], $this->ran->getArrayCopy());
        self::assertSame('a', self::fulfilled($first)->state->data);
        self::assertSame('b', self::fulfilled($second)->state->data);
    }

    #[Test]
    public function durationsRunUntilEachStageSettles(): void
    {
        $pending = $this->promises->pending();
        $pipeline = $this->pipeline([
            Stage::data('sleep', static function (int $n): int {
                usleep(2000);

                return $n;
            }),
            Stage::state('wait', static fn(PayloadState $state): mixed => $pending),
        ]);

        $outcome = Outcome::of($pipeline->run(PayloadState::create(data: 1)));
        $this->tasks->run();
        usleep(3000);
        $pending->resolve(PayloadState::create(data: 2));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertGreaterThanOrEqual(2_000_000, $run->stages[0]->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->stages[0]->durationNs);
        self::assertGreaterThanOrEqual(3_000_000, $run->stages[1]->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->stages[1]->durationNs);
        self::assertGreaterThanOrEqual($run->stages[0]->durationNs + $run->stages[1]->durationNs, $run->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->durationNs);
        self::assertSame(1.0, $run->metric('processor.wait.success'));
        self::assertSame(0.0, $run->metric('processor.wait.failure'));
    }

    // ── Error strategies ─────────────────────────────────────────────────

    #[Test]
    #[DataProvider('failures')]
    #[Group('fail-closed')]
    public function failFastRejectsAtTheFirstFailureWithTheErrorInTheState(string $how): void
    {
        $cause = new \RuntimeException('declined', 402);
        $outcome = Outcome::of($this->pipeline([
            Stage::data('total', static fn(int $n): int => $n + 1),
            $this->failing(name: 'payment', how: $how, error: $cause),
            $this->recording('receipt'),
        ])->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $error = self::rejected($outcome);
        self::assertInstanceOf(StageFailedException::class, $error);
        self::assertSame(FrameworkCode::StageFailed, $error->errorCode);
        self::assertSame('[FW_9343] The stage "payment" failed and the pipeline halted; the error is the last one of the state.', $error->getMessage());
        self::assertSame($cause, $error->getPrevious());
        self::assertNotNull($error->state);
        self::assertSame(2, $error->state->data);
        self::assertSame(2, $error->state->version);
        self::assertSame(['payment', \RuntimeException::class, 402, 'declined'], [$error->state->errors[0]->stage, $error->state->errors[0]->type, $error->state->errors[0]->code, $error->state->errors[0]->message]);
        self::assertSame([], $this->ran->getArrayCopy());
    }

    #[Test]
    #[DataProvider('failures')]
    #[Group('fail-closed')]
    public function aRefusalRejectsThePromiseAsItWasThrown(string $how): void
    {
        $refusal = new class ('sold out') extends \RuntimeException implements Conflict {};
        $outcome = Outcome::of($this->pipeline([$this->failing(name: 'reserve', how: $how, error: $refusal), $this->recording('receipt')])->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        self::assertSame($refusal, self::rejected($outcome));
        self::assertSame([], $this->ran->getArrayCopy());
    }

    /** @return iterable<string, array{string}> */
    public static function failures(): iterable
    {
        yield 'a stage that throws' => ['throws'];
        yield 'a stage whose promise rejects' => ['rejects'];
    }

    #[Test]
    public function accumulateKeepsEveryErrorAndChainsTheNextStage(): void
    {
        $outcome = Outcome::of($this->pipeline(stages: [
            $this->failing(name: 'first', how: 'throws', error: new \RuntimeException('one')),
            Stage::data('increment', static fn(int $n): int => $n + 1),
            $this->failing(name: 'second', how: 'rejects', error: new \DomainException('two')),
        ], strategy: ErrorStrategy::Accumulate)->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame(2, $run->state->data);
        self::assertSame(['one', 'two'], array_map(static fn(ProcessingError $error): string => $error->message, $run->state->errors));
        self::assertSame(['first', 'second'], array_map(static fn(ProcessingError $error): string => $error->stage, $run->state->errors));
        self::assertSame([StageOutcome::Failed, StageOutcome::Succeeded, StageOutcome::Failed], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $run->stages));
        self::assertGreaterThanOrEqual(0, $run->stages[0]->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->stages[0]->durationNs);
        self::assertGreaterThanOrEqual(0, $run->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->durationNs);
    }

    /** @param list<string> $messages */
    #[Test]
    #[DataProvider('customDecisions')]
    public function customAsksTheHandlerForEachError(ErrorAction $action, array $messages): void
    {
        /** @var ArrayObject<int, string> $seen */
        $seen = new ArrayObject();
        $outcome = Outcome::of($this->pipeline(
            stages: [
                $this->failing(name: 'flaky', how: 'rejects', error: new \RuntimeException('flaky')),
                Stage::data('increment', static fn(int $n): int => $n + 1),
            ],
            strategy: ErrorStrategy::Custom,
            handler: static function (ProcessingError $error) use ($seen, $action): ErrorAction {
                $seen->append($error->stage);

                return $action;
            },
        )->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame(['flaky'], $seen->getArrayCopy());
        self::assertSame(2, $run->state->data);
        self::assertSame($messages, array_map(static fn(ProcessingError $error): string => $error->message, $run->state->errors));
        self::assertSame(StageOutcome::Failed, $run->stages[0]->outcome);
    }

    /** @return iterable<string, array{ErrorAction, list<string>}> */
    public static function customDecisions(): iterable
    {
        yield 'continue keeps the error' => [ErrorAction::Continue, ['flaky']];
        yield 'skip leaves it out' => [ErrorAction::Skip, []];
    }

    #[Test]
    #[Group('fail-closed')]
    public function customHaltRejectsAndTheRemainingStagesDoNotRun(): void
    {
        $outcome = Outcome::of($this->pipeline(
            stages: [$this->failing(name: 'flaky', how: 'throws', error: new \RuntimeException('flaky')), $this->recording('after')],
            strategy: ErrorStrategy::Custom,
            handler: static fn(ProcessingError $error): ErrorAction => ErrorAction::Halt,
        )->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $error = self::rejected($outcome);
        self::assertInstanceOf(StageFailedException::class, $error);
        self::assertSame(FrameworkCode::StageFailed, $error->errorCode);
        self::assertSame('flaky', $error->state?->errors[0]->message);
        self::assertSame([], $this->ran->getArrayCopy());
    }

    #[Test]
    #[DataProvider('failures')]
    #[Group('fail-closed')]
    public function anErrorIsADefectTheChainRejectsWithUnchangedUnderEveryStrategy(string $how): void
    {
        $defect = new \TypeError('defect');
        $outcome = Outcome::of($this->pipeline(
            stages: [$this->failing(name: 'broken', how: $how, error: $defect), $this->recording('after')],
            strategy: ErrorStrategy::Accumulate,
        )->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        self::assertSame($defect, self::rejected($outcome));
        self::assertSame([], $this->ran->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStageThatSettlesWithNoStateIsRefused(): void
    {
        $promises = $this->promises;
        $outcome = Outcome::of($this->pipeline(
            stages: [Stage::state('forgot-return', static fn(PayloadState $state): mixed => $promises->resolved(null)), $this->recording('after')],
            strategy: ErrorStrategy::Accumulate,
        )->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $error = self::rejected($outcome);
        self::assertInstanceOf(FlowException::class, $error);
        self::assertSame(FrameworkCode::NotAState, $error->errorCode);
        self::assertSame('[FW_9344] The stage "forgot-return" returned null, not a KaririCode\Framework\Core\State\PayloadState.', $error->getMessage());
        self::assertSame([], $this->ran->getArrayCopy());
    }

    // ── Skipping ─────────────────────────────────────────────────────────

    #[Test]
    public function aSkippedStageDoesNotRunAndTakesNoTime(): void
    {
        $statePipeline = (new StatePipeline([
            Stage::data('increment', static fn(int $n): int => $n + 1),
            $this->recording('analytics'),
            Stage::data('double', static fn(int $n): int => $n * 2),
        ]))->skipping('analytics');

        $outcome = Outcome::of((new AsyncPipeline(pipeline: $statePipeline, promises: $this->promises))->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame(4, $run->state->data);
        self::assertSame([], $this->ran->getArrayCopy());
        self::assertSame([StageOutcome::Succeeded, StageOutcome::Skipped, StageOutcome::Succeeded], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $run->stages));
        self::assertSame(0, $run->stages[1]->durationNs);
        self::assertNull($run->metric('processor.analytics.duration'));
    }

    #[Test]
    public function aRunThatEndsOnASkippedStageIsStillMeasured(): void
    {
        $statePipeline = (new StatePipeline([
            Stage::data('sleep', static function (int $n): int {
                usleep(1000);

                return $n;
            }),
            $this->recording('analytics'),
        ]))->skipping('analytics');

        $outcome = Outcome::of((new AsyncPipeline(pipeline: $statePipeline, promises: $this->promises))->run(PayloadState::create(data: 1)));
        $this->tasks->run();

        $run = self::fulfilled($outcome);
        self::assertSame(StageOutcome::Skipped, $run->stages[1]->outcome);
        self::assertGreaterThanOrEqual($run->stages[0]->durationNs, $run->durationNs);
        self::assertGreaterThanOrEqual(1_000_000, $run->durationNs);
        self::assertLessThan(self::FIVE_SECONDS, $run->durationNs);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param list<Stage>                                $stages
     * @param (\Closure(ProcessingError): ErrorAction)|null $handler
     */
    private function pipeline(array $stages, ErrorStrategy $strategy = ErrorStrategy::FailFast, ?\Closure $handler = null): AsyncPipeline
    {
        return new AsyncPipeline(pipeline: new StatePipeline(stages: $stages, strategy: $strategy, handler: $handler), promises: $this->promises);
    }

    /** A stage that records its name when it runs and passes the state on. */
    private function recording(string $name): Stage
    {
        $ran = $this->ran;

        return Stage::state($name, static function (PayloadState $state) use ($ran, $name): PayloadState {
            $ran->append($name);

            return $state;
        });
    }

    /** A stage that fails with `$error`: thrown when `$how` is "throws", as a rejected promise otherwise. */
    private function failing(string $name, string $how, \Throwable $error): Stage
    {
        $promises = $this->promises;

        return Stage::state($name, static fn(PayloadState $state): mixed => $how === 'throws' ? throw $error : $promises->rejected($error));
    }

    private static function fulfilled(Outcome $outcome): PipelineRun
    {
        self::assertTrue($outcome->settled, 'the run settled');
        self::assertNull($outcome->reason, 'the run fulfilled');
        self::assertInstanceOf(PipelineRun::class, $outcome->value);

        return $outcome->value;
    }

    private static function rejected(Outcome $outcome): \Throwable
    {
        self::assertTrue($outcome->settled, 'the run settled');
        self::assertNotNull($outcome->reason, 'the run rejected');

        return $outcome->reason;
    }
}
