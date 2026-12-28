<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

// ── Pipeline: ErrorStrategy ──────────────────────────────────────────
// What a pipeline does when a stage throws.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the three error strategies of ARFA 1.3 §4.3.1. FailFast, the
 * default, halts at the first stage that throws, with FlowException 9343
 * carrying the state and the error: a failure is never mistaken for a
 * result. Accumulate adds each error to the state and runs the next
 * stage, so the caller must read `$state->errors` (Theorem 4.4.3).
 * Custom asks a handler for an ErrorAction per error.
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
 * use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $pipeline = new StatePipeline(
 *     stages: [
 *         Stage::data('coupon', static fn(int $cents): int => throw new RuntimeException('expired')),
 *         Stage::data('shipping', static fn(int $cents): int => $cents + 500),
 *     ],
 *     strategy: ErrorStrategy::Accumulate,
 * );
 * $state = $pipeline->run(PayloadState::create(990))->state;
 *
 * assert($state->data === 1490 && $state->errors[0]->stage === 'coupon');
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.3.1, §4.3.3, §4.4 (Theorem 4.4.3);
 * Spec V4.3.3 §8.3 (fail closed by default).
 *
 * @api
 */
enum ErrorStrategy
{
    case FailFast;
    case Accumulate;
    case Custom;
}
