<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAPreparationErrorException ─────────────────────────
// A validation phase that answered out of contract (code 9350).
// ─────────────────────────────────────────────────────────────────────

/**
 * The validation phase of a preparation returned something other than a
 * list of PreparationError or a ValidationResult, or an invalid
 * ValidationResult with no error. The phase fixes it, so the family is
 * Configuration (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9350
 * (FrameworkCode::NotAPreparationError). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * FlowException, so a catch of that name takes it with the other failures
 * of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Exception\NotAPreparationErrorException;
 *
 * $preparation = new Preparation(
 *     sanitize: static fn(mixed $raw): mixed => $raw,
 *     validate: static fn(mixed $clean): string => 'ok',   // must be a list of PreparationError
 *     transform: static fn(mixed $clean): mixed => $clean,
 *     construct: static fn(mixed $ready): mixed => $ready,
 * );
 *
 * try {
 *     $preparation->prepare(['quantity' => 1]);
 * } catch (NotAPreparationErrorException $refused) {
 *     assert($refused->type === 'string');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NotAPreparationErrorException extends ConfigurationBase implements FlowException
{
    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    /** The position of the entry in the list, from 1; 0 when the answer is not a list. */
    public private(set) int $position = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAPreparationError, message: $message);
    }

    public static function returned(string $type): self
    {
        $failure = new self('The validation phase returns a list of KaririCode\\Framework\\Core\\Preparation\\PreparationError or a KaririCode\\Contract\\Result\\ValidationResult, not ' . $type . '.');
        $failure->type = $type;

        return $failure;
    }

    public static function listHolding(string $type, int $position): self
    {
        $failure = new self('The validation phase returned a list holding ' . $type . ' at #' . $position . '; each entry is a KaririCode\\Framework\\Core\\Preparation\\PreparationError.');
        $failure->type = $type;
        $failure->position = $position;

        return $failure;
    }

    public static function invalidWithoutErrors(): self
    {
        return new self('The validation phase returned a ValidationResult that is invalid and lists no error.');
    }
}
