<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Adaptive;

use KaririCode\Framework\Exception\InvalidRuleException;
use KaririCode\Framework\Core\Pipeline\PipelineRun;

// ── Adaptive: ThresholdRule ──────────────────────────────────────────
// One operator-written rule: when a metric crosses a threshold, do
// this.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds one ThresholdRule of ARFA 1.3 §9.3: a metric of the run, a
 * comparison, a threshold and the action to take when the comparison
 * holds. The metric is one a PipelineRun reports (`pipeline.duration`,
 * `pipeline.state.version`, `pipeline.errors.count`,
 * `processor.{stage}.duration`, `.success` or `.failure`), and a rule
 * whose stage did not run in a given run does not match it. Rules are
 * explicit and auditable: no rule is learned or generated (§9.5).
 *
 * Preconditions: the metric is one of the names above; the threshold is
 * a finite number.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Adaptive\AdaptationAction;
 * use KaririCode\Framework\Core\Adaptive\Comparison;
 * use KaririCode\Framework\Core\Adaptive\ThresholdRule;
 *
 * $rule = new ThresholdRule(
 *     metric: 'pipeline.errors.count',
 *     comparison: Comparison::Above,
 *     threshold: 0.0,
 *     action: AdaptationAction::alert('The order flow accumulated errors.'),
 * );
 *
 * assert($rule->holds(['pipeline.errors.count' => 2.0]));
 * assert(!$rule->holds(['pipeline.errors.count' => 0.0]));
 * ```
 *
 * References: ADR-015; ARFA 1.3 §9.2, §9.3, §9.5.
 *
 * @api
 */
final readonly class ThresholdRule
{
    private const string METRIC = '/\A(?:pipeline\.(?:duration|state\.version|errors\.count)|processor\.[a-z0-9][a-z0-9._-]{0,63}\.(?:duration|success|failure))\z/';

    /** @throws InvalidRuleException 9360 for a metric no run reports or a threshold that is not finite */
    public function __construct(
        public string $metric,
        public Comparison $comparison,
        public float $threshold,
        public AdaptationAction $action,
    ) {
        if (preg_match(self::METRIC, $metric) !== 1) {
            throw InvalidRuleException::unknownMetric();
        }

        if (!is_finite($threshold)) {
            throw InvalidRuleException::notFinite();
        }
    }

    public function matches(PipelineRun $run): bool
    {
        return $this->holds($run->metrics());
    }

    /**
     * Whether the rule holds for a run's metrics, listed as
     * PipelineRun::metrics() lists them; a metric the run lacks holds
     * nothing.
     *
     * @param array<string, float> $metrics
     */
    public function holds(array $metrics): bool
    {
        $value = $metrics[$this->metric] ?? null;

        return $value !== null && $this->comparison->holds(value: $value, threshold: $this->threshold);
    }
}
