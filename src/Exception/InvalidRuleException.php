<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidRuleException ──────────────────────────────────
// A threshold rule of the wrong form (code 9360).
// ─────────────────────────────────────────────────────────────────────

/**
 * A rule of adaptive control that is not a ThresholdRule, or a
 * ThresholdRule that names no metric of ARFA 1.3 §9.2 a run reports, or
 * has a threshold that is not finite.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9360
 * (FrameworkCode::InvalidRule). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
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
 * use KaririCode\Framework\Core\Adaptive\AdaptationAction;
 * use KaririCode\Framework\Core\Adaptive\Comparison;
 * use KaririCode\Framework\Core\Adaptive\ThresholdRule;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\InvalidRuleException;
 *
 * try {
 *     new ThresholdRule('latency', Comparison::Above, 200.0, AdaptationAction::alert('Slow.'));
 * } catch (InvalidRuleException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidRule);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-017; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidRuleException extends ConfigurationBase implements FlowConfigurationException
{
    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidRule, message: $message);
    }

    public static function unknownMetric(): self
    {
        return new self('A threshold rule names a metric of ARFA 1.3 §9.2 that a pipeline run reports.');
    }

    public static function notFinite(): self
    {
        return new self('A threshold rule has a finite threshold.');
    }

    public static function notAThresholdRule(string $type): self
    {
        $failure = new self('Adaptive control takes ThresholdRule entries, not ' . $type . '.');
        $failure->type = $type;

        return $failure;
    }
}
