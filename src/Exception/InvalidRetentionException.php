<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidRetentionException ─────────────────────────────
// A bounded retention that keeps nothing (code 9331).
// ─────────────────────────────────────────────────────────────────────

/**
 * A bounded retention policy asked to keep fewer than one transition.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9331
 * (FrameworkCode::InvalidRetention). Its private constructor fixes the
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
 *     RetentionPolicy::bounded(0);   // InvalidRetentionException FW_9331
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidRetentionException extends ConfigurationBase implements FlowConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidRetention, message: $message);
    }

    public static function belowOne(): self
    {
        return new self('A bounded retention policy keeps at least one transition.');
    }
}
