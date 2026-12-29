<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

// ── Pipeline: ErrorAction ────────────────────────────────────────────
// What a Custom error handler decides about one failed stage.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the three decisions of ARFA 1.3 §4.3.1 for a stage that threw
 * under the Custom strategy: Continue adds the error to the state and
 * runs the next stage, Halt stops the pipeline with FlowException 9343,
 * Skip runs the next stage and leaves the error out of the state. The
 * three cover every error, so no failure goes unhandled (Definition
 * 4.3.1).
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
 * use KaririCode\Framework\Core\Pipeline\ErrorAction;
 * use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Core\State\ProcessingError;
 *
 * $pipeline = new StatePipeline(
 *     stages: [Stage::data('analytics', static fn(int $cents): int
 *         => throw new RuntimeException('down'))],
 *     strategy: ErrorStrategy::Custom,
 *     handler: static fn(ProcessingError $error): ErrorAction
 *         => $error->stage === 'analytics' ? ErrorAction::Skip : ErrorAction::Halt,
 * );
 * $run = $pipeline->run(PayloadState::create(990));
 *
 * assert($run->state->data === 990 && $run->state->errors === []);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.3.1, §4.3.3 (Definition 4.3.1).
 *
 * @api
 */
enum ErrorAction
{
    case Continue;
    case Halt;
    case Skip;
}
