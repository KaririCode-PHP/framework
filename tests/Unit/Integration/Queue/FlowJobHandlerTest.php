<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Queue;

use DateTimeImmutable;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Exception\FrameworkCode;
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
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A flow served as a job handler of the released kariricode/queue 6, run by
 * its own JobQueue on the memory driver (ADR-022).
 */
#[CoversClass(FlowJobHandler::class)]
#[CoversClass(QueueDelivery::class)]
#[CoversClass(JobRejectedException::class)]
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
        $envelope = new JobEnvelope(job: new SendWelcome(email: 'nope', name: ''), id: JobIdentifier::at(new DateTimeImmutable('2026-12-18T12:00:00+00:00')), createdAt: new DateTimeImmutable('2026-12-18T12:00:00+00:00'));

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
            decode: static fn(QueueDelivery $delivery): array => $delivery->job instanceof SendWelcome ? ['email' => $delivery->job->email, 'name' => $delivery->job->name] : [],
            encode: FlowJobHandler::settle(...),
            observe: $observe,
        ));
    }
}
