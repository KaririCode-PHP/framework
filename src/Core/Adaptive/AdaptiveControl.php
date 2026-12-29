<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Adaptive;

use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\InvalidRuleException;
use KaririCode\Framework\Exception\TooManyRulesException;

// ── Adaptive: AdaptiveControl ────────────────────────────────────────
// ARFA's feedback loop at level 1: after a run, evaluate the rules and
// reconfigure the pipeline for the next run.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs Algorithm 6 of ARFA 1.3 §9.4 once per run, the evaluation
 * frequency of the Core level: evaluate() returns the actions of the
 * rules the run matches, in rule order; adapt() applies them to the
 * pipeline and returns the pipeline for the next run, with every
 * SkipStage action in force, while the run that matched is left as it
 * was (§3.4.2). Its cost per run is bounded: at most MAX_RULES rules,
 * each a single comparison, which is the budget KaririCode asks of the
 * adaptive loop (Spec E-012); metrics kept and adapted across requests
 * are level 3 (kariricode/runtime). It measures, compares and actuates;
 * it does not learn, diagnose or invent rules (§9.5).
 *
 * Preconditions: at most MAX_RULES rules; every entry is a
 * ThresholdRule; a SkipStage action names a stage of the pipeline it
 * adapts.
 *
 * Thread-safety: immutable.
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
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StageOutcome;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $control = new AdaptiveControl([new ThresholdRule(
 *     metric: 'pipeline.state.version',
 *     comparison: Comparison::Above,
 *     threshold: 1.0,
 *     action: AdaptationAction::skipStage('analytics'),
 * )]);
 * $pipeline = new StatePipeline([
 *     Stage::data('total', static fn(int $cents): int => $cents + 100),
 *     Stage::data('analytics', static fn(int $cents): int => $cents),
 * ]);
 *
 * $run = $pipeline->run(PayloadState::create(990));
 * $next = $control->adapt($pipeline, $control->evaluate($run));
 *
 * assert($next->run(PayloadState::create(990))->stages[1]->outcome === StageOutcome::Skipped);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §3.4.2, §9 (Algorithm 6); Spec V4.3.3
 * §3 (P3), E-012.
 *
 * @api
 */
final readonly class AdaptiveControl
{
    /** Rules evaluated after each run at most: the loop's CPU budget (Spec E-012). */
    public const int MAX_RULES = 32;

    /** @var list<ThresholdRule> */
    public array $rules;

    /**
     * @param array<mixed> $rules evaluated in this order
     *
     * @throws FlowConfigurationException 9360 for an entry that is no ThresholdRule, 9361 for more than MAX_RULES
     */
    public function __construct(array $rules)
    {
        if (count($rules) > self::MAX_RULES) {
            throw TooManyRulesException::above(self::MAX_RULES);
        }

        $this->rules = array_map(
            static fn(mixed $rule): ThresholdRule => $rule instanceof ThresholdRule ? $rule : throw InvalidRuleException::notAThresholdRule(get_debug_type($rule)),
            array_values($rules),
        );
    }

    /**
     * The actions of the rules `$run` matches, in rule order.
     *
     * @return list<AdaptationAction>
     */
    public function evaluate(PipelineRun $run): array
    {
        $metrics = $run->metrics();
        $matched = array_filter($this->rules, static fn(ThresholdRule $rule): bool => $rule->holds($metrics));

        return array_values(array_map(static fn(ThresholdRule $rule): AdaptationAction => $rule->action, $matched));
    }

    /**
     * The pipeline for the next run: `$pipeline` with every SkipStage
     * action of `$actions` applied; alerts change nothing.
     *
     * @param list<AdaptationAction> $actions
     *
     * @throws FlowConfigurationException 9345 for a SkipStage action on a stage the pipeline does not have
     */
    public function adapt(StatePipeline $pipeline, array $actions): StatePipeline
    {
        return array_reduce(
            array: $actions,
            callback: static fn(StatePipeline $next, AdaptationAction $action): StatePipeline => $action->kind === AdaptationKind::SkipStage ? $next->skipping($action->target) : $next,
            initial: $pipeline,
        );
    }
}
