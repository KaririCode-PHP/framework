<?php

declare(strict_types=1);

namespace KaririCode\Framework\Preparation;

// ── Preparation: PreparationError ────────────────────────────────────
// One reason an input was rejected: the field, a code and a message.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names one validation failure of a DPO's input, the ValidationError of
 * ARFA 1.3 §5.2: the field it concerns, a stable code a client can act
 * on (kariricode/validator's error codes fit as they are) and a message
 * for people. A protocol encodes the list as its error response, HTTP as
 * a 422 body, so the message names the field and the constraint, never
 * the rejected value (ARFA 1.3 §12.3).
 *
 * Preconditions: none; the validation phase builds it.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.');
 *
 * References: ADR-015; ARFA 1.3 §5.2, §5.3 (Algorithm 3), §12.3.
 *
 * @experimental
 */
final readonly class PreparationError
{
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
    ) {}
}
