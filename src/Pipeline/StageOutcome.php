<?php

declare(strict_types=1);

namespace KaririCode\Framework\Pipeline;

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
 *     $run->stages[0]->outcome === StageOutcome::Succeeded;
 *
 * References: ADR-015; ARFA 1.3 §9.2, §9.3 (SkipProcessor).
 *
 * @experimental
 */
enum StageOutcome
{
    case Succeeded;
    case Failed;
    case Skipped;
}
