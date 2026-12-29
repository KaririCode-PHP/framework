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
 * ```php
 * use KaririCode\Framework\Integration\Queue\QueueDelivery;
 * use KaririCode\Queue\Contract\Job;
 * use KaririCode\Queue\Core\JobEnvelope;
 * use KaririCode\Queue\Core\JobIdentifier;
 *
 * $job = new class implements Job {
 *     public string $order = 'A-1001';
 * };
 * $envelope = new JobEnvelope(
 *     $job,
 *     new JobIdentifier('0190b6f2-1c4e-7a31-9d2b-5f0c8e7a4b10'),
 *     new DateTimeImmutable('2026-01-01'),
 * );
 * $decode = static fn(QueueDelivery $delivery): array
 *     => ['order' => $delivery->job->order, 'attempts' => $delivery->envelope->attempts];
 *
 * assert($decode(new QueueDelivery($job, $envelope)) === ['order' => 'A-1001', 'attempts' => 0]);
 * ```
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
