<?php

declare(strict_types=1);

namespace KaririCode\Framework\Preparation;

use Closure;
use KaririCode\Framework\Exception\FlowException;

// ── Preparation: Preparation ─────────────────────────────────────────
// ARFA's DPO gateway: sanitize, validate and transform the raw input,
// in that order, and build the DPO only when nothing was rejected.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs Algorithm 3 of ARFA 1.3 §5.3 over one input and enforces what the
 * algorithm leaves to discipline: sanitize first, so validation sees
 * clean input; validate next, collecting every error; transform and
 * construct the DPO only when there is no error, so invalid data never
 * reaches a domain type or a PayloadState (§3.5). Each phase is a
 * closure, so the rules come from where they live: the attribute
 * processors of kariricode/sanitizer, kariricode/validator and
 * kariricode/transformer, rule maps, or plain code, without the kernel
 * depending on any of them (ADR-003). The validation phase returns a
 * list of PreparationError; anything else stops the preparation with
 * 9350 instead of passing for an error or for no error. The DPO is a
 * `final readonly class` with a constructor only (Spec V4.3.3 §5.1),
 * built by the construct phase from the prepared input.
 *
 * Preconditions: the phases are pure functions of their input; the
 * construct phase returns the DPO.
 *
 * Thread-safety: immutable; one preparation serves every request when
 * its phases hold no state.
 *
 * Side effects: whatever the phases do.
 *
 * Example:
 *
 *     $preparation = new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(trim(...), $raw) : $raw,
 *         validate: static fn(mixed $clean): array => isset($clean['email']) ? [] : [new PreparationError(field: 'email', code: 'required', message: 'The email is required.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $ready): SignUp => new SignUp(...$ready),
 *     );
 *     $result = $preparation->prepare($request->getParsedBody());
 *
 * References: ADR-015; ARFA 1.3 §3.5, §5 (Algorithm 3), §12.1; Spec
 * V4.3.3 §5.1, §8.2.
 *
 * @experimental
 */
final readonly class Preparation
{
    /**
     * @param Closure $sanitize fn(mixed $raw): mixed, cleans the raw input (trim, strip tags, normalize)
     * @param Closure $validate fn(mixed $clean): list<PreparationError>, one error per broken constraint, or none
     * @param Closure $transform fn(mixed $clean): mixed, converts valid input for the DPO (parse dates, hash passwords)
     * @param Closure $construct fn(mixed $ready): mixed, builds the DPO from the prepared input
     */
    public function __construct(
        public Closure $sanitize,
        public Closure $validate,
        public Closure $transform,
        public Closure $construct,
    ) {}

    /** @throws FlowException 9350 when the validation phase returns anything but a list of PreparationError */
    public function prepare(mixed $input): PreparationResult
    {
        return $this->validated(($this->sanitize)($input));
    }

    // ── Phases ───────────────────────────────────────────────────────────

    /** @throws FlowException 9350 */
    private function validated(mixed $clean): PreparationResult
    {
        $errors = self::errors(($this->validate)($clean));

        return $errors === [] ? PreparationResult::prepared(($this->construct)(($this->transform)($clean))) : PreparationResult::rejected($errors);
    }

    /**
     * @return list<PreparationError>
     *
     * @throws FlowException 9350
     */
    private static function errors(mixed $entries): array
    {
        if (!is_array($entries)) {
            throw FlowException::notAPreparationError(get_debug_type($entries));
        }

        $errors = [];

        /** @var mixed $entry */
        foreach (array_values($entries) as $position => $entry) {
            $errors[] = $entry instanceof PreparationError
                ? $entry
                : throw FlowException::notAPreparationError('a list holding ' . get_debug_type($entry) . ' at #' . ($position + 1));
        }

        return $errors;
    }
}
