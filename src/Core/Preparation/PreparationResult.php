<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Preparation;

// ── Preparation: PreparationResult ───────────────────────────────────
// The outcome of preparing one input: the DPO, or every reason it was
// rejected.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returned by Preparation::prepare(), a domain Result object for the
 * expected outcome of validation (Spec V4.3.3 §8.2): either the DPO the
 * construct phase built from the prepared data, with no errors, or every
 * PreparationError of the validation phase, with no DPO. Rejection is a
 * normal branch the caller handles on every call, so it is a value here
 * and never an exception.
 *
 * Preconditions: built through prepared() or rejected().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 *
 * $preparation = new Preparation(
 *     sanitize: static fn(mixed $raw): mixed => array_map(trim(...), $raw),
 *     validate: static fn(array $clean): array => str_contains($clean['email'], '@')
 *         ? []
 *         : [new PreparationError('email', 'email', 'The email must be a valid address.')],
 *     transform: static fn(array $clean): array => array_map(strtolower(...), $clean),
 *     construct: static fn(array $ready): object => (object) $ready,
 * );
 *
 * $result = $preparation->prepare(['email' => 'ana']);
 *
 * assert(!$result->isValid() && $result->value === null);
 * assert($result->errors[0]->code === 'email');
 * ```
 *
 * References: ADR-015; ARFA 1.3 §5.3 (Algorithm 3), §5.5; Spec V4.3.3
 * §8.1, §8.2.
 *
 * @api
 */
final readonly class PreparationResult
{
    /** @param list<PreparationError> $errors */
    private function __construct(
        public mixed $value,
        public array $errors,
    ) {}

    public static function prepared(mixed $value): self
    {
        return new self(value: $value, errors: []);
    }

    /** @param non-empty-list<PreparationError> $errors */
    public static function rejected(array $errors): self
    {
        return new self(value: null, errors: $errors);
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }
}
