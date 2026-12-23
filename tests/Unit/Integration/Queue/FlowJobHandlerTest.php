<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Queue;

use DateTimeImmutable;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\JobNotSettledException;
use KaririCode\Framework\Exception\JobRejectedException;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Framework\Integration\Queue\QueueDelivery;
use KaririCode\Framework\Tests\Support\SendWelcome;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\Queue\Core\Driver\MemoryDriver;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobIdentifier;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Core\Middleware\RetryMiddleware;
use KaririCode\Queue\Exception\PermanentFailureException;
use KaririCode\Queue\ValueObject\DispatchOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A flow served as a job handler of the released kariricode/queue 6, run by
 * its own JobQueue on the memory driver (ADR-022).
 */
#[CoversClass(FlowJobHandler::class)]
#[CoversClass(QueueDelivery::class)]
#[CoversClass(JobRejectedException::class)]
#[CoversClass(JobNotSettledException::class)]
final class FlowJobHandlerTest extends TestCase
{
    #[Test]
    public function aValidJobRunsTheFlowAndCompletes(): void
    {
        $seen = [];
        $queue = self::queue(static function (FlowResult $result, QueueDelivery $delivery) use (&$seen): void {
            $data = $result->run?->state->data;
            $seen[] = [$data instanceof SignUp ? $data->name : '', $delivery->job instanceof SendWelcome ? $delivery->job->email : ''];
        });
        $queue->dispatch(new SendWelcome(email: 'ANA@EXAMPLE.COM', name: 'ana'));

        self::assertTrue($queue->processNext()?->success);
        self::assertSame([['Ana', 'ANA@EXAMPLE.COM']], $seen);
        self::assertSame(0, $queue->status()->failed);
    }

    #[Test]
    public function aRejectedJobGoesToTheDeadLetterQueueAtOnce(): void
    {
        $queue = self::queue();
        $envelope = $queue->dispatch(new SendWelcome(email: 'nope', name: ''), new DispatchOptions(maxRetries: 3));

        $result = $queue->processNext();

        self::assertFalse($result?->success);
        self::assertInstanceOf(PermanentFailureException::class, $result->exception);
        self::assertNull($queue->processNext(), 'no retry is scheduled');
        self::assertSame([$envelope->id->value], array_map(static fn(JobEnvelope $failed): string => $failed->id->value, self::driver($queue)->failed('default')));
        self::assertSame('[FW_9371] The preparation of the flow rejected the input of the job; the errors are data.', self::driver($queue)->failed('default')[0]->failReason);
    }

    #[Test]
    public function theQueuesRetryMiddlewareLetsTheRejectionThrough(): void
    {
        $queue = self::queue();
        $queue->addMiddleware(new RetryMiddleware());
        $queue->dispatch(new SendWelcome(email: 'nope', name: 'ana'), new DispatchOptions(maxRetries: 3));

        $result = $queue->processNext();

        self::assertInstanceOf(PermanentFailureException::class, $result?->exception);
        self::assertInstanceOf(JobRejectedException::class, $result->exception->getPrevious(), 'not wrapped twice');
        self::assertCount(1, self::driver($queue)->failed('default'));
    }

    #[Test]
    public function aRejectionCarriesTheJobAndTheErrorsAsData(): void
    {
        $envelope = self::envelope(new SendWelcome(email: 'nope', name: ''));

        try {
            self::handler()->handle($envelope->job, $envelope);
            self::fail('Expected PermanentFailureException');
        } catch (PermanentFailureException $e) {
            $cause = $e->getPrevious();
            self::assertInstanceOf(JobRejectedException::class, $cause);
            self::assertSame($envelope->id->value, $e->jobId);
            self::assertSame(FrameworkCode::JobRejected, $cause->errorCode);
            self::assertSame($envelope->id->value, $cause->jobId);
            self::assertSame(['email', 'name'], array_map(static fn(PreparationError $error): string => $error->field, $cause->errors));
            self::assertStringNotContainsString($envelope->id->value, $cause->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEncoderThatReturnsTheRejectionFailsTheJobOnceAndForAll(): void
    {
        $queue = new JobQueue(new MemoryDriver());
        $queue->registerHandler(SendWelcome::class, self::returning([]));
        $queue->dispatch(new SendWelcome(email: 'nope', name: ''), new DispatchOptions(maxRetries: 3));

        $result = $queue->processNext();

        self::assertFalse($result?->success);
        self::assertInstanceOf(PermanentFailureException::class, $result->exception);
        $cause = $result->exception->getPrevious();
        self::assertInstanceOf(JobNotSettledException::class, $cause);
        self::assertSame(FrameworkCode::JobNotSettled, $cause->errorCode);
        self::assertSame('array', $cause->type);
        self::assertNull($queue->processNext(), 'the flow does not run again');
        self::assertSame('[FW_9374] The encoder of a queue edge settles the job with null or throws, and never answers with array.', self::driver($queue)->failed('default')[0]->failReason);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerForACompletedRunFailsTheJobToo(): void
    {
        $envelope = self::envelope(new SendWelcome(email: 'ana@example.com', name: 'ana'));

        try {
            self::returning(false)->handle($envelope->job, $envelope);
            self::fail('Expected PermanentFailureException');
        } catch (PermanentFailureException $e) {
            self::assertSame($envelope->id->value, $e->jobId);
            self::assertInstanceOf(JobNotSettledException::class, $e->getPrevious());
            self::assertSame('bool', $e->getPrevious()->type);
        }
    }

    #[Test]
    public function aHandlerBuiltForAFlowSettlesItsJobs(): void
    {
        $queue = new JobQueue(new MemoryDriver());
        $queue->registerHandler(SendWelcome::class, FlowJobHandler::forFlow(flow: SignUpFlow::build(), decode: self::decode(...)));
        $queue->dispatch(new SendWelcome(email: 'ana@example.com', name: 'ana'));
        $queue->dispatch(new SendWelcome(email: 'nope', name: 'ana'), new DispatchOptions(maxRetries: 3));

        self::assertTrue($queue->processNext()?->success);
        $rejected = $queue->processNext();
        self::assertInstanceOf(PermanentFailureException::class, $rejected->exception);
        self::assertInstanceOf(JobRejectedException::class, $rejected->exception->getPrevious());
        self::assertNull($queue->processNext());
    }

    /** With the RetryMiddleware that QueueServiceProvider::create() adds. */
    #[Test]
    #[Group('fail-closed')]
    public function theQueueTriesAFailureAgainAndNeverARefusal(): void
    {
        $thrown = [new class ('no such item') extends \RuntimeException implements NotFound {}, new \RuntimeException('The server is away.')];
        $flow = SignUpFlow::build();

        foreach ([0, 1] as $failure) {
            $queue = new JobQueue(new MemoryDriver());
            $queue->addMiddleware(new RetryMiddleware());
            $queue->registerHandler(SendWelcome::class, FlowJobHandler::forFlow(
                flow: new Flow(preparation: $flow->preparation, pipeline: new StatePipeline([Stage::state('reserve', static fn(PayloadState $state): PayloadState => throw $thrown[$failure])]), retention: $flow->retention),
                decode: self::decode(...),
            ));
            $queue->dispatch(new SendWelcome(email: 'ana@example.com', name: 'ana'), new DispatchOptions(maxRetries: 3));
            $queue->processNext();

            self::assertCount(1 - $failure, self::driver($queue)->failed('default'), $thrown[$failure]->getMessage());
        }
    }

    private static function queue(?\Closure $observe = null): JobQueue
    {
        $queue = new JobQueue(new MemoryDriver());
        $queue->registerHandler(SendWelcome::class, self::handler($observe));

        return $queue;
    }

    private static function driver(JobQueue $queue): MemoryDriver
    {
        $driver = $queue->driver;
        self::assertInstanceOf(MemoryDriver::class, $driver);

        return $driver;
    }

    private static function handler(?\Closure $observe = null): FlowJobHandler
    {
        return new FlowJobHandler(new FlowEdge(
            flow: SignUpFlow::build(),
            decode: self::decode(...),
            encode: FlowJobHandler::settle(...),
            observe: $observe,
        ));
    }

    /** A handler whose encoder returns `$answer` for every run, as one written for another protocol does. */
    private static function returning(mixed $answer): FlowJobHandler
    {
        return new FlowJobHandler(new FlowEdge(
            flow: SignUpFlow::build(),
            decode: self::decode(...),
            encode: static fn(): mixed => $answer,
        ));
    }

    /** @return array<string, string> */
    private static function decode(QueueDelivery $delivery): array
    {
        return $delivery->job instanceof SendWelcome ? ['email' => $delivery->job->email, 'name' => $delivery->job->name] : [];
    }

    private static function envelope(SendWelcome $job): JobEnvelope
    {
        $at = new DateTimeImmutable('2026-12-18T12:00:00+00:00');

        return new JobEnvelope(job: $job, id: JobIdentifier::at($at), createdAt: $at);
    }
}
