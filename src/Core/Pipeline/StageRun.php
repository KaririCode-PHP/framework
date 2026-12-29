<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

// ── Pipeline: StageRun ───────────────────────────────────────────────
// What one stage did in one run: its outcome and how long it took.
// ─────────────────────────────────────────────────────────────────────

/**
 * Records one stage of a PipelineRun: its name, how it ended and its
 * duration in hrtime() nanoseconds, the per-processor measurements of
 * ARFA 1.3 §9.2. A skipped stage took no time.
 *
 * Preconditions: built by StatePipeline::run(); the duration is not
 * negative.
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
 * foreach ($run->stages as $stage) {
 *     $timings[$stage->stage] = $stage->durationMs();
 * }
 *
 * assert(array_keys($timings) === ['tax'] && $timings['tax'] >= 0.0);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §9.2, §10.1.
 *
 * @api
 */
final readonly class StageRun
{
    public function __construct(
        public string $stage,
        public StageOutcome $outcome,
        public int $durationNs,
    ) {}

    public function durationMs(): float
    {
        return $this->durationNs / 1_000_000;
    }
}
