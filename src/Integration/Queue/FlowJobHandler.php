<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Queue;

use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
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
 * handle() hands a QueueDelivery to the edge, and the answer of the
 * encoder is dropped, since a job answers no one. settle() is the encoder
 * a handler needs: a completed run returns null; a rejected run throws the
 * queue's PermanentFailureException with a JobRejectedException (9371),
 * which carries the errors, as its cause. Input the flow rejected cannot
 * pass on a retry, so the queue sends the job to the dead-letter queue at
 * once, with or without its RetryMiddleware. What a stage throws reaches
 * the queue unchanged, and its retry policy decides.
 *
 * Preconditions: the edge's decode closure takes a QueueDelivery.
 *
 * Thread-safety: immutable; a worker runs one job of a fiber at a time,
 * and the edge holds no per-job state.
 *
 * Side effects: what the flow does.
 *
 * Example:
 *
 *     $queue->registerHandler(SendReceipt::class, new FlowJobHandler(new FlowEdge(
 *         flow: $receiptFlow,
 *         decode: static fn(QueueDelivery $delivery): array => ['order' => $delivery->job->orderId],
 *         encode: FlowJobHandler::settle(...),
 *     )));
 *
 * References: ADR-016, ADR-021, ADR-022; kariricode/queue ADR-018 (retry
 * by category).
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

    #[Override]
    public function handle(Job $job, JobEnvelope $envelope): void
    {
        $this->edge->handle(new QueueDelivery(job: $job, envelope: $envelope));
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
