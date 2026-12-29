<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

use KaririCode\Framework\Core\State\PayloadState;

// ── Pipeline: PipelineRun ────────────────────────────────────────────
// What one run of a pipeline produced: the final state and the
// measurements of every stage.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returned by StatePipeline::run(): the state the last stage produced,
 * one StageRun per stage in order, and the run's duration in hrtime()
 * nanoseconds. metrics() lists the per-execution metrics of ARFA 1.3
 * §9.2 by name (`pipeline.duration` in milliseconds,
 * `pipeline.state.version`, `pipeline.errors.count`, and
 * `processor.{name}.duration`, `.success` and `.failure` for each stage
 * that ran) and metric() answers one of them, which is what adaptive
 * rules read and an exporter can forward, so a run is observable
 * without a metrics port (ARFA P5).
 *
 * Preconditions: built by StatePipeline::run().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $pipeline = new StatePipeline([Stage::data('tax', static fn(int $cents): int => $cents + 99)]);
 * $run = $pipeline->run(PayloadState::create(990));
 *
 * assert($run->state->data === 1089);
 * assert($run->metric('processor.tax.success') === 1.0);
 * assert($run->metric('processor.payment.duration') === null);   // it did not run
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.3.2 (Algorithm 1), §9.2, §10.1.
 *
 * @api
 */
final readonly class PipelineRun
{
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

    /**
     * Every ARFA 1.3 §9.2 metric of this run, by name: the pipeline's
     * three, then the duration, success and failure of each stage that
     * ran, in stage order; a skipped stage reports none.
     *
     * @return array<string, float>
     */
    public function metrics(): array
    {
        $metrics = [
            'pipeline.duration' => $this->durationMs(),
            'pipeline.state.version' => (float) $this->state->version,
            'pipeline.errors.count' => (float) count($this->state->errors),
        ];

        foreach ($this->stages as $stage) {
            if ($stage->outcome === StageOutcome::Skipped) {
                continue;
            }

            $metrics['processor.' . $stage->stage . '.duration'] = $stage->durationMs();
            $metrics['processor.' . $stage->stage . '.success'] = $stage->outcome === StageOutcome::Succeeded ? 1.0 : 0.0;
            $metrics['processor.' . $stage->stage . '.failure'] = $stage->outcome === StageOutcome::Failed ? 1.0 : 0.0;
        }

        return $metrics;
    }

    /** The ARFA 1.3 §9.2 metric of this run named `$name`, or null when the run has none by that name. */
    public function metric(string $name): ?float
    {
        return $this->metrics()[$name] ?? null;
    }
}
