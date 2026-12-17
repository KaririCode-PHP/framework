<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use ArrayObject;
use DateTimeImmutable;
use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\AsyncPipeline;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StageRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Tests\Support\FrozenClock;
use KaririCode\Framework\Tests\Support\Outcome;
use KaririCode\Framework\Tests\Support\QueuedPromiseFactory;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\TaskQueue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The flow and its edge on an event loop (ADR-018): Flow::runAsync()
 * gives the result run() gives, through a promise, and FlowEdge::
 * handleAsync() decodes, runs, observes and encodes on the same chain.
 */
#[CoversClass(Flow::class)]
#[CoversClass(FlowEdge::class)]
#[CoversClass(FlowResult::class)]
#[CoversClass(AsyncPipeline::class)]
final class AsyncFlowTest extends TestCase
{
    private TaskQueue $tasks;

    private QueuedPromiseFactory $promises;

    /** @var ArrayObject<int, string> */
    private ArrayObject $persisted;

    #[\Override]
    protected function setUp(): void
    {
        $this->tasks = new TaskQueue();
        $this->promises = new QueuedPromiseFactory($this->tasks);
        $this->persisted = new ArrayObject();
    }

    // ── Flow ─────────────────────────────────────────────────────────────

    #[Test]
    public function aValidInputRunsOnPromisesToTheResultRunWouldGive(): void
    {
        $flow = $this->flow();

        $outcome = Outcome::of($flow->runAsync(input: ['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana'], promises: $this->promises, metadata: ['correlation_id' => 'req-1']));

        self::assertFalse($outcome->settled);
        self::assertSame([], $this->persisted->getArrayCopy(), 'no stage runs before the loop does');

        $this->tasks->run();

        $result = self::flowResult($outcome);
        self::assertFalse($result->isRejected());
        self::assertNotNull($result->run);
        $state = $result->run->state;
        self::assertEquals(new SignUp(email: 'ana@example.com', name: 'Ana'), $state->data);
        self::assertSame(2, $state->version);
        self::assertSame('req-1', $state->metadata['correlation_id'] ?? null);
        self::assertSame(1_000_000_000_000_000_000, $state->timestamp);
        self::assertSame([StageOutcome::Succeeded, StageOutcome::Succeeded], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $result->run->stages));
        self::assertSame($flow, $result->next);
        self::assertSame([], $result->actions);
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedInputFulfillsWithItsErrorsAndNoStageRuns(): void
    {
        $flow = $this->flow();

        $outcome = Outcome::of($flow->runAsync(input: ['email' => 'nope', 'name' => 'ana'], promises: $this->promises));
        $this->tasks->run();

        $result = self::flowResult($outcome);
        self::assertTrue($result->isRejected());
        self::assertSame(['email'], array_map(static fn(PreparationError $error): string => $error->field, $result->errors));
        self::assertSame($flow, $result->next);
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    public function adaptiveControlAdaptsTheNextFlowOnceTheRunSettles(): void
    {
        $alert = AdaptationAction::alert('A sign-up was persisted.');
        $flow = $this->flow(control: new AdaptiveControl([
            new ThresholdRule(metric: 'processor.persist.success', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::skipStage('persist')),
            new ThresholdRule(metric: 'pipeline.state.version', comparison: Comparison::Above, threshold: 1.0, action: $alert),
        ]));

        $first = Outcome::of($flow->runAsync(input: ['email' => 'ana@example.com', 'name' => 'ana'], promises: $this->promises));
        $this->tasks->run();
        $next = self::flowResult($first)->next;

        self::assertSame($alert, self::flowResult($first)->actions[1]);
        self::assertSame(['persist'], $next->pipeline->skipped);
        self::assertSame([], $flow->pipeline->skipped);

        $second = Outcome::of($next->runAsync(input: ['email' => 'bia@example.com', 'name' => 'bia'], promises: $this->promises));
        $this->tasks->run();

        self::assertSame(StageOutcome::Skipped, self::flowResult($second)->run?->stages[1]->outcome);
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function metadataTheStateRefusesRejectsTheRunInsteadOfThrowing(): void
    {
        $outcome = Outcome::of($this->flow()->runAsync(input: ['email' => 'ana@example.com', 'name' => 'ana'], promises: $this->promises, metadata: ['tags' => ['a', 'b']]));
        $this->tasks->run();

        self::assertInstanceOf(FlowConfigurationException::class, $outcome->reason);
        self::assertSame(FrameworkCode::InvalidMetadata, $outcome->reason->errorCode);
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPreparationPhaseThatThrowsRejectsTheRun(): void
    {
        $cause = new \RuntimeException('sanitizer down');
        $flow = new Flow(
            preparation: self::preparation(sanitize: static fn(mixed $raw): mixed => throw $cause),
            pipeline: new StatePipeline([]),
            retention: RetentionPolicy::full(),
        );

        $outcome = Outcome::of($flow->runAsync(input: [], promises: $this->promises));
        $this->tasks->run();

        self::assertSame($cause, $outcome->reason);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStageThatFailsUnderFailFastRejectsTheRun(): void
    {
        $cause = new \RuntimeException('mailer down');
        $promises = $this->promises;
        $flow = new Flow(
            preparation: self::preparation(),
            pipeline: new StatePipeline([Stage::state('mail', static fn(PayloadState $state): mixed => $promises->rejected($cause))]),
            retention: RetentionPolicy::full(),
        );

        $outcome = Outcome::of($flow->runAsync(input: 'x', promises: $this->promises));
        $this->tasks->run();

        self::assertInstanceOf(FlowException::class, $outcome->reason);
        self::assertSame(FrameworkCode::StageFailed, $outcome->reason->errorCode);
        self::assertSame($cause, $outcome->reason->getPrevious());
    }

    // ── Edge ─────────────────────────────────────────────────────────────

    #[Test]
    public function theEdgeDecodesRunsObservesAndEncodesOnTheLoop(): void
    {
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $promises = $this->promises;
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $arguments): mixed => is_array($arguments) ? $arguments['input'] ?? null : null,
            encode: static function (FlowResult $result, mixed $arguments) use ($calls, $promises): mixed {
                $calls[] = 'encode';

                return $promises->resolved(['data' => ['signUp' => ['email' => self::email($result)]]]);
            },
            metadata: static fn(mixed $arguments): array => ['correlation_id' => is_array($arguments) && is_string($arguments['id'] ?? null) ? $arguments['id'] : ''],
            observe: static function (FlowResult $result, mixed $arguments) use ($calls): void {
                $calls[] = sprintf('observe %s %s', $result->isRejected() ? 'rejected' : 'completed', $result->run?->state->metadata['correlation_id'] ?? '?');
            },
        );

        $outcome = Outcome::of($edge->handleAsync(['id' => 'req-7', 'input' => ['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']], $this->promises));

        self::assertSame([], $calls->getArrayCopy());

        $this->tasks->run();

        self::assertNull($outcome->reason);
        self::assertSame(['data' => ['signUp' => ['email' => 'ana@example.com']]], $outcome->value);
        self::assertSame(['observe completed req-7', 'encode'], $calls->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedInputIsObservedAndEncodedOnTheLoopToo(): void
    {
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static fn(FlowResult $result): int => count($result->errors),
        );

        $outcome = Outcome::of($edge->handleAsync(['email' => 'nope', 'name' => 'ana'], $this->promises));
        $this->tasks->run();

        self::assertSame(1, $outcome->value);
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDecoderThatThrowsRejectsAndNothingElseRuns(): void
    {
        $cause = new \UnexpectedValueException('not protobuf');
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => throw $cause,
            encode: static function () use ($calls): null {
                $calls[] = 'encode';

                return null;
            },
        );

        $outcome = Outcome::of($edge->handleAsync('garbage', $this->promises));
        $this->tasks->run();

        self::assertSame($cause, $outcome->reason);
        self::assertSame([], $calls->getArrayCopy());
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMetadataClosureThatThrowsRejectsBeforeTheDecoder(): void
    {
        $cause = new \UnexpectedValueException('no request id');
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static function (mixed $request) use ($calls): mixed {
                $calls[] = 'decode';

                return $request;
            },
            encode: static fn(FlowResult $result): mixed => $result,
            metadata: static fn(mixed $request): array => throw $cause,
        );

        $outcome = Outcome::of($edge->handleAsync(['email' => 'ana@example.com', 'name' => 'ana'], $this->promises));
        $this->tasks->run();

        self::assertSame($cause, $outcome->reason);
        self::assertSame([], $calls->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anObserverThatThrowsRejectsAndTheEncoderDoesNotRun(): void
    {
        $cause = new \RuntimeException('telemetry down');
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static function () use ($calls): null {
                $calls[] = 'encode';

                return null;
            },
            observe: static fn(FlowResult $result): mixed => throw $cause,
        );

        $outcome = Outcome::of($edge->handleAsync(['email' => 'ana@example.com', 'name' => 'ana'], $this->promises));
        $this->tasks->run();

        self::assertSame($cause, $outcome->reason);
        self::assertSame([], $calls->getArrayCopy());
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * The sign-up flow of the suites, whose persist stage answers with a
     * promise, as a stage on a non-blocking driver would.
     */
    private function flow(?AdaptiveControl $control = null): Flow
    {
        $persisted = $this->persisted;
        $promises = $this->promises;
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? strtolower(trim($value)) : $value, $raw) : $raw,
            validate: static fn(mixed $clean): array => is_array($clean) && is_string($clean['email'] ?? null) && str_contains($clean['email'], '@')
                ? []
                : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')],
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );
        $pipeline = new StatePipeline(
            stages: [
                Stage::data('normalize', static fn(SignUp $signUp): SignUp => new SignUp(email: $signUp->email, name: ucfirst($signUp->name))),
                Stage::state('persist', static function (PayloadState $state) use ($persisted, $promises): mixed {
                    $persisted->append($state->data instanceof SignUp ? $state->data->email : '');

                    return $promises->resolved($state);
                }),
            ],
            strategy: ErrorStrategy::FailFast,
        );

        return new Flow(preparation: $preparation, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), control: $control, clock: new FrozenClock(new DateTimeImmutable('@1000000000')));
    }

    /** A preparation that passes the input through, or whose sanitizer is `$sanitize`. */
    private static function preparation(?\Closure $sanitize = null): Preparation
    {
        $same = static fn(mixed $value): mixed => $value;

        return new Preparation(sanitize: $sanitize ?? $same, validate: static fn(mixed $clean): array => [], transform: $same, construct: $same);
    }

    private static function email(FlowResult $result): string
    {
        $signUp = $result->run?->state->data;

        return $signUp instanceof SignUp ? $signUp->email : '';
    }

    private static function flowResult(Outcome $outcome): FlowResult
    {
        self::assertTrue($outcome->settled, 'the flow settled');
        self::assertNull($outcome->reason, 'the flow fulfilled');
        self::assertInstanceOf(FlowResult::class, $outcome->value);

        return $outcome->value;
    }

    private static function field(mixed $fields, string $name): string
    {
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    }
}
