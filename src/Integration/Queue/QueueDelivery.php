<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Queue;

use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Core\JobEnvelope;

// ── Integration: QueueDelivery ───────────────────────────────────────
// The native request of a flow served as a queue job handler.
// ─────────────────────────────────────────────────────────────────────

/**
 * What FlowJobHandler hands to its FlowEdge for one delivery of a job:
 * the job of kariricode/queue and its envelope, with the identifier, the
 * attempts and the context the producer propagated. The edge's decode
 * closure reads the flow's input from the job (ADR-016, ADR-022).
 *
 * Preconditions: the worker decoded the envelope from the store.
 *
 * Thread-safety: immutable; one delivery per run of the handler.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     decode: static fn(QueueDelivery $delivery): array => ['order' => $delivery->job->orderId],
 *
 * References: ADR-016, ADR-022.
 *
 * @see https://github.com/KaririCode-PHP/queue
 *
 * @api
 */
final readonly class QueueDelivery
{
    public function __construct(
        public Job $job,
        public JobEnvelope $envelope,
    ) {}
}
