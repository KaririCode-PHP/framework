<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

// ── Pipeline: StageOutcome ───────────────────────────────────────────
// How one stage of a run ended.
// ─────────────────────────────────────────────────────────────────────

/**
 * Tells a StageRun apart: Succeeded returned the next state, Failed
 * threw (whatever the strategy then did with the error), Skipped did not
 * run because adaptive control took it out of later runs. The success
 * and failure counters of ARFA 1.3 §9.2 count the first two.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StageOutcome;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $pipeline = new StatePipeline([Stage::data('tax', static fn(int $cents): int => $cents + 99)]);
 * $run = $pipeline->run(PayloadState::create(990));
 * $skipped = $pipeline->skipping('tax')->run(PayloadState::create(990));
 *
 * assert($run->stages[0]->outcome === StageOutcome::Succeeded);
 * assert($skipped->stages[0]->outcome === StageOutcome::Skipped);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §9.2, §9.3 (SkipProcessor).
 *
 * @api
 */
enum StageOutcome
{
    case Succeeded;
    case Failed;
    case Skipped;
}
