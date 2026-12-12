<?php

declare(strict_types=1);

namespace KaririCode\Framework\Adaptive;

// ── Adaptive: AdaptationKind ─────────────────────────────────────────
// What an adaptation action does.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the adaptation actions of ARFA 1.3 §9.3 the kernel applies or
 * reports. SkipStage (SkipProcessor) takes a stage out of the next runs
 * of the pipeline; Alert (EmitAlert) changes nothing and is returned for
 * the application to log or page. The other actions of §9.3 belong to
 * the components that own what they change: kariricode/circuit-breaker
 * (EnableCircuitBreaker), kariricode/runtime (ScaleWorkerPool) and
 * kariricode/cache (SwitchCacheStrategy).
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     AdaptationAction::skipStage('analytics')->kind === AdaptationKind::SkipStage;
 *
 * References: ADR-015; ARFA 1.3 §9.3, §9.5.
 *
 * @experimental
 */
enum AdaptationKind
{
    case SkipStage;
    case Alert;
}
