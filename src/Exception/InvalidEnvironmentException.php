<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidEnvironmentException ───────────────────────────
// An environment variable that names no environment (code 9303).
// ─────────────────────────────────────────────────────────────────────

/**
 * The environment variable the application reads names none of local,
 * testing, staging and production.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9303
 * (FrameworkCode::InvalidEnvironment). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * ConfigurationException, so a catch of that name takes it with the other
 * failures of its block.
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
 *     Environment::fromResolver($resolver, 'APP_ENV');   // APP_ENV=prod: InvalidEnvironmentException FW_9303
 *
 * References: ADR-008; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidEnvironmentException extends ConfigurationBase implements ConfigurationException
{
    /** The environment variable. */
    public private(set) string $variable = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidEnvironment, message: $message);
    }

    public static function fromVariable(string $variable): self
    {
        $failure = new self('The environment variable ' . self::quote($variable) . ' must be local, testing, staging or production.');
        $failure->variable = $variable;

        return $failure;
    }
}
