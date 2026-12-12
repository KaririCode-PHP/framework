<?php

declare(strict_types=1);

namespace KaririCode\Framework\Pipeline;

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
 *     $handler = static fn(ProcessingError $error): ErrorAction
 *         => $error->stage === 'analytics' ? ErrorAction::Skip : ErrorAction::Halt;
 *
 * References: ADR-015; ARFA 1.3 §4.3.1, §4.3.3 (Definition 4.3.1).
 *
 * @experimental
 */
enum ErrorAction
{
    case Continue;
    case Halt;
    case Skip;
}
