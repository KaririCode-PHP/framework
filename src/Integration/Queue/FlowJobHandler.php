<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Queue;

use Closure;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\JobNotSettledException;
use KaririCode\Framework\Exception\JobRejectedException;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Contract\JobHandler;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Exception\PermanentFailureException;
use Override;

// ── Integration: FlowJobHandler ──────────────────────────────────────
// A kariricode/queue job handler that runs a flow through its FlowEdge.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves a FlowEdge as a job handler of kariricode/queue 6 (ADR-022):
 * handle() hands a QueueDelivery to the edge, whose encoder settles the
 * job: it returns null, since a job answers no one, or throws. settle() is
 * that encoder, and forFlow() builds the handler of a flow with it: a
 * completed run returns null; a rejected run throws the
 * queue's PermanentFailureException with a JobRejectedException (9371),
 * which carries the errors, as its cause. Input the flow rejected cannot
 * pass on a retry, so the queue sends the job to the dead-letter queue at
 * once, with or without its RetryMiddleware. What a stage refuses reaches
 * the queue as it was thrown, and what fails in one as a
 * StageFailedException (9343), so its retry policy decides on the family of
 * the first and tries the second again (ADR-026). An encoder that
 * answers anything but null may be returning a rejection the queue would
 * take for a success, so the job fails closed, permanently: the flow has
 * run, and a retry would run it again (ADR-025).
 *
 * Preconditions: the edge's decode closure takes a QueueDelivery, and its
 * encoder returns null or throws; any other answer is the application's
 * defect, 9374.
 *
 * Thread-safety: immutable; a worker runs one job of a fiber at a time,
 * and the edge holds no per-job state.
 *
 * Side effects: what the flow does.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Integration\Queue\FlowJobHandler;
 * use KaririCode\Framework\Integration\Queue\QueueDelivery;
 * use KaririCode\Queue\Contract\Job;
 * use KaririCode\Queue\Core\Driver\MemoryDriver;
 * use KaririCode\Queue\Core\JobQueue;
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
 * $job = new class implements Job {
 *     public int $quantity = 2;
 * };
 * $handler = FlowJobHandler::forFlow($flow, static fn(QueueDelivery $delivery): array
 *     => ['quantity' => $delivery->job->quantity]);
 * $driver = new MemoryDriver();
 * $queue = new JobQueue($driver);
 * $queue->registerHandler($job::class, $handler);
 * $queue->dispatch($job);
 *
 * assert($queue->processNext()?->success === true);
 * ```
 *
 * References: ADR-016, ADR-021, ADR-022, ADR-025; kariricode/queue
 * ADR-018 (retry by category).
 *
 * @see https://github.com/KaririCode-PHP/queue
 *
 * @api
 */
final readonly class FlowJobHandler implements JobHandler
{
    /** @param FlowEdge<QueueDelivery> $edge the flow, decoding the delivery and settling the job */
    public function __construct(
        public FlowEdge $edge,
    ) {}

    /**
     * The handler of a flow, its edge already settling jobs with settle().
     *
     * @param Closure(QueueDelivery): mixed $decode the input of the flow, from the job and its envelope
     */
    public static function forFlow(Flow $flow, Closure $decode): self
    {
        return new self(new FlowEdge(flow: $flow, decode: $decode, encode: self::settle(...)));
    }

    /** @throws PermanentFailureException when the encoder answers with something other than null; the cause is a JobNotSettledException (9374) */
    #[Override]
    public function handle(Job $job, JobEnvelope $envelope): void
    {
        $answer = $this->edge->handle(new QueueDelivery(job: $job, envelope: $envelope));

        if ($answer !== null) {
            throw PermanentFailureException::ofJob(jobId: $envelope->id->value, previous: JobNotSettledException::fromEncoder(get_debug_type($answer)));
        }
    }

    /**
     * The encoder of a job: null for a completed run.
     *
     * @throws PermanentFailureException when the preparation rejected the job's input; the cause is a JobRejectedException (9371)
     */
    public static function settle(FlowResult $result, QueueDelivery $delivery): null
    {
        if (!$result->isRejected()) {
            return null;
        }

        $jobId = $delivery->envelope->id->value;

        throw PermanentFailureException::ofJob(jobId: $jobId, previous: JobRejectedException::byFlow(jobId: $jobId, errors: $result->errors));
    }
}
