<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: TooManyRulesException ─────────────────────────────────
// More rules than adaptive control evaluates (code 9361).
// ─────────────────────────────────────────────────────────────────────

/**
 * More threshold rules than adaptive control evaluates after each run,
 * which keeps its cost per run bounded.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9361
 * (FrameworkCode::TooManyRules). Its private constructor fixes the code;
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
 * use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
 * use KaririCode\Framework\Core\Adaptive\Comparison;
 * use KaririCode\Framework\Core\Adaptive\ThresholdRule;
 * use KaririCode\Framework\Exception\TooManyRulesException;
 *
 * $rule = new ThresholdRule(
 *     'pipeline.duration', Comparison::Above, 200.0, AdaptationAction::alert('Slow.'),
 * );
 *
 * try {
 *     new AdaptiveControl(array_fill(0, 33, $rule));
 * } catch (TooManyRulesException $refused) {
 *     assert($refused->limit === 32);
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
final class TooManyRulesException extends ConfigurationBase implements FlowConfigurationException
{
    /** The most rules adaptive control takes. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::TooManyRules, message: $message);
    }

    public static function above(int $limit): self
    {
        $failure = new self('Adaptive control evaluates at most ' . $limit . ' rules after each run, so its cost per run stays bounded.');
        $failure->limit = $limit;

        return $failure;
    }
}
