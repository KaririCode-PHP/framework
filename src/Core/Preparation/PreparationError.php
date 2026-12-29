<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Preparation;

use KaririCode\Contract\Result\ValidationError;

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
 * ```php
 * use KaririCode\Contract\Result\ValidationError;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 *
 * $error = new PreparationError(
 *     field: 'email',
 *     code: 'email',
 *     message: 'The email must be a valid address.',   // never the rejected value
 * );
 *
 * assert($error instanceof ValidationError && $error->field === 'email');
 * ```
 *
 * It is kariricode/contract's ValidationError, so the errors of a rejected
 * run reach every protocol through kariricode/exception's Failure
 * (ADR-023).
 *
 * References: ADR-015, ADR-023; ARFA 1.3 §5.2, §5.3 (Algorithm 3), §12.3.
 *
 * @api
 */
final readonly class PreparationError implements ValidationError
{
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
    ) {}
}
