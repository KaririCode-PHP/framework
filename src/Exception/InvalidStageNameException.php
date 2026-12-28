<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidStageNameException ─────────────────────────────
// A stage name of the wrong form (code 9340).
// ─────────────────────────────────────────────────────────────────────

/**
 * A stage name that is not 1 to 64 lowercase letters, digits, ".", "_" or
 * "-", starting with a letter or a digit.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9340
 * (FrameworkCode::InvalidStageName). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * FlowConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\InvalidStageNameException;
 *
 * try {
 *     Stage::data('Validate Order', static fn(mixed $order): mixed => $order);
 * } catch (InvalidStageNameException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidStageName);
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
final class InvalidStageNameException extends ConfigurationBase implements FlowConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidStageName, message: $message);
    }

    public static function malformed(): self
    {
        return new self('A stage name is 1 to 64 lowercase letters, digits, ".", "_" or "-", and starts with a letter or a digit.');
    }
}
