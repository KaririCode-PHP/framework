<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Preparation;

use Closure;
use KaririCode\Contract\Result\SanitizationResult;
use KaririCode\Contract\Result\TransformationResult;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Contract\Sanitizer\Sanitizer;
use KaririCode\Contract\Transformer\Transformer;
use KaririCode\Contract\Validator\Validator;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\NotAPreparationErrorException;

// ── Preparation: Preparation ─────────────────────────────────────────
// ARFA's DPO gateway: sanitize, validate and transform the raw input,
// in that order, and build the DPO only when nothing was rejected.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns raw input into a validated input object, or into the list of its
 * errors, by Algorithm 3 of ARFA 1.3 §5.3, and enforces what the
 * algorithm leaves to discipline: sanitize first, so validation sees
 * clean input; validate next, collecting every error; transform and
 * construct the DPO only when there is no error, so invalid data never
 * reaches a domain type or a PayloadState (§3.5). Each phase is a
 * closure, so the rules come from where they live: the attribute
 * processors of kariricode/sanitizer, kariricode/validator and
 * kariricode/transformer, rule maps, or plain code, without the kernel
 * depending on any of them (ADR-003). The validation phase returns a
 * list of PreparationError or a kariricode/contract ValidationResult,
 * whose errors become PreparationErrors; anything else, or a result that
 * is invalid and lists no error, stops the preparation with 9350 instead
 * of passing for an error or for no error. The sanitize and transform
 * phases may return the contract's SanitizationResult and
 * TransformationResult, which are unwrapped, so the engines of those
 * components plug in as they are (contract ADR-010). The DPO is a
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
 * $result = $preparation->prepare(['email' => '  Ana@Shop.test ']);
 *
 * assert($result->isValid() && $result->value->email === 'ana@shop.test');
 * ```
 *
 * through() builds the gateway from the contract's Sanitizer, Validator
 * and Transformer ports (ADR-021).
 *
 * References: ADR-015; ARFA 1.3 §3.5, §5 (Algorithm 3), §12.1; Spec
 * V4.3.3 §5.1, §8.2; kariricode/contract ADR-010 (result contracts).
 *
 * @api
 */
final readonly class Preparation
{
    /**
     * @param Closure $sanitize fn(mixed $raw): mixed, cleans the raw input (trim, strip tags, normalize); a SanitizationResult is unwrapped
     * @param Closure $validate fn(mixed $clean): list<PreparationError>|ValidationResult, one error per broken constraint, or none
     * @param Closure $transform fn(mixed $clean): mixed, converts valid input for the DPO (parse dates, hash passwords); a TransformationResult is unwrapped
     * @param Closure $construct fn(mixed $ready): mixed, builds the DPO from the prepared input
     */
    public function __construct(
        public Closure $sanitize,
        public Closure $validate,
        public Closure $transform,
        public Closure $construct,
    ) {}

    /**
     * The DPO gateway of the processor family, through the ports of
     * kariricode/contract: kariricode/sanitizer's SanitizationProcessor,
     * kariricode/validator's ValidationProcessor and kariricode/transformer's
     * TransformationProcessor implement them, each with its rule map, and
     * any other implementation plugs in the same way. Without a
     * transformer, the clean input reaches the construct phase as it is.
     *
     * @param Closure $construct fn(mixed $ready): mixed, builds the DPO from the prepared input
     */
    public static function through(Sanitizer $sanitizer, Validator $validator, ?Transformer $transformer, Closure $construct): self
    {
        return new self(
            sanitize: $sanitizer->sanitize(...),
            validate: $validator->validate(...),
            transform: $transformer === null ? static fn(mixed $clean): mixed => $clean : $transformer->transform(...),
            construct: $construct,
        );
    }

    /** @throws FlowException 9350 when the validation phase returns anything but a list of PreparationError or a consistent ValidationResult */
    public function prepare(mixed $input): PreparationResult
    {
        return $this->validated(self::sanitized(($this->sanitize)($input)));
    }

    // ── Phases ───────────────────────────────────────────────────────────

    /** @throws FlowException 9350 */
    private function validated(mixed $clean): PreparationResult
    {
        $errors = self::errors(($this->validate)($clean));

        return $errors === [] ? PreparationResult::prepared(($this->construct)(self::transformed(($this->transform)($clean)))) : PreparationResult::rejected($errors);
    }

    /** The clean data of a kariricode/contract SanitizationResult; any other value as it is. */
    private static function sanitized(mixed $value): mixed
    {
        return $value instanceof SanitizationResult ? $value->sanitized : $value;
    }

    /** The converted data of a kariricode/contract TransformationResult; any other value as it is. */
    private static function transformed(mixed $value): mixed
    {
        return $value instanceof TransformationResult ? $value->transformed : $value;
    }

    /**
     * @return list<PreparationError>
     *
     * @throws FlowException 9350
     */
    private static function errors(mixed $entries): array
    {
        if ($entries instanceof ValidationResult) {
            return self::fromResult($entries);
        }

        if (!is_array($entries)) {
            throw NotAPreparationErrorException::returned(get_debug_type($entries));
        }

        $errors = [];

        /** @var mixed $entry Psalm reports a mixed assignment that no @var declares (E-077); an entry is checked below. */
        foreach (array_values($entries) as $position => $entry) {
            $errors[] = $entry instanceof PreparationError
                ? $entry
                : throw NotAPreparationErrorException::listHolding(get_debug_type($entry), $position + 1);
        }

        return $errors;
    }

    /**
     * Every error of a kariricode/contract ValidationResult, in its order.
     * A result that is invalid and lists no error breaks the contract and
     * is refused, so it never passes for valid input (fail closed).
     *
     * @return list<PreparationError>
     *
     * @throws FlowException 9350
     */
    private static function fromResult(ValidationResult $result): array
    {
        if (!$result->isValid && $result->errors === []) {
            throw NotAPreparationErrorException::invalidWithoutErrors();
        }

        return array_map(
            static fn(ValidationError $error): PreparationError => new PreparationError(field: $error->field, code: $error->code, message: $error->message),
            $result->errors,
        );
    }
}
