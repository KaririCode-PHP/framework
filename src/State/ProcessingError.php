<?php

declare(strict_types=1);

namespace KaririCode\Framework\State;

use Throwable;

// ── State: ProcessingError ───────────────────────────────────────────
// A failure a stage left in the state: which stage, of what kind, with
// what code and message.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries one error of a PayloadState, as the ProcessingError of ARFA
 * 1.3 §4.3.2: the stage that failed, the class of what it threw, that
 * exception's code and its message. The exception itself is not kept,
 * so a state holds no stack trace and no object graph of the failure;
 * the message is the stage's own, so a stage that may put input in its
 * messages is redacted before the errors leave the process (ARFA 1.3
 * §10.4, §12.3).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $error = ProcessingError::of(stage: 'payment', error: $exception);
 *     $state = $state->withError($error); // same version, one more error
 *
 * References: ADR-015; ARFA 1.3 §4.1 (Axiom 4.1.3), §4.3.2, §12.3.
 *
 * @experimental
 */
final readonly class ProcessingError
{
    public function __construct(
        public string $stage,
        public string $type,
        public int $code,
        public string $message,
    ) {}

    public static function of(string $stage, Throwable $error): self
    {
        $code = $error->getCode();

        return new self(
            stage: $stage,
            type: $error::class,
            code: is_int($code) ? $code : 0,
            message: $error->getMessage(),
        );
    }
}
