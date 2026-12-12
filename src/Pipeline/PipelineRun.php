<?php

declare(strict_types=1);

namespace KaririCode\Framework\Pipeline;

use KaririCode\Framework\State\PayloadState;

// ── Pipeline: PipelineRun ────────────────────────────────────────────
// What one run of a pipeline produced: the final state and the
// measurements of every stage.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returned by StatePipeline::run(): the state the last stage produced,
 * one StageRun per stage in order, and the run's duration in hrtime()
 * nanoseconds. metric() answers by name the per-execution metrics of
 * ARFA 1.3 §9.2 (`pipeline.duration` in milliseconds,
 * `pipeline.state.version`, `pipeline.errors.count`, and
 * `processor.{name}.duration`, `.success` and `.failure` for each stage
 * that ran), which is what adaptive rules read and an exporter can
 * forward, so a run is observable without a metrics port (ARFA P5).
 *
 * Preconditions: built by StatePipeline::run().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $run = $pipeline->run($state);
 *     $run->state->errors;                       // what Accumulate collected
 *     $run->metric('processor.payment.duration'); // milliseconds, or null if it did not run
 *
 * References: ADR-015; ARFA 1.3 §4.3.2 (Algorithm 1), §9.2, §10.1.
 *
 * @experimental
 */
final readonly class PipelineRun
{
    private const string PROCESSOR_METRIC = '/\Aprocessor\.([a-z0-9][a-z0-9._-]{0,63})\.(duration|success|failure)\z/';

    /** @param list<StageRun> $stages */
    public function __construct(
        public PayloadState $state,
        public array $stages,
        public int $durationNs,
    ) {}

    public function durationMs(): float
    {
        return $this->durationNs / 1_000_000;
    }

    /** The ARFA 1.3 §9.2 metric of this run named `$name`, or null when the run has none by that name. */
    public function metric(string $name): ?float
    {
        return match ($name) {
            'pipeline.duration' => $this->durationMs(),
            'pipeline.state.version' => $this->state->version,
            'pipeline.errors.count' => count($this->state->errors),
            default => $this->processorMetric($name),
        };
    }

    // ── Metrics ──────────────────────────────────────────────────────────

    private function processorMetric(string $name): ?float
    {
        if (preg_match(pattern: self::PROCESSOR_METRIC, subject: $name, matches: $match) !== 1) {
            return null;
        }

        /** @var StageRun|null $stage */
        $stage = array_find($this->stages, static fn(StageRun $run): bool => $run->stage === $match[1]);

        if ($stage === null || $stage->outcome === StageOutcome::Skipped) {
            return null;
        }

        return match ($match[2]) {
            'duration' => $stage->durationMs(),
            'success' => $stage->outcome === StageOutcome::Succeeded ? 1.0 : 0.0,
            default => $stage->outcome === StageOutcome::Failed ? 1.0 : 0.0,
        };
    }
}
