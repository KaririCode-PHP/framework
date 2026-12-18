<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Adaptive;

use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptationKind;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StageRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\ProcessingError;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\InvalidRuleException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AdaptiveControl::class)]
#[CoversClass(ThresholdRule::class)]
#[CoversClass(AdaptationAction::class)]
#[CoversClass(Comparison::class)]
#[CoversClass(PipelineRun::class)]
final class AdaptiveControlTest extends TestCase
{
    // ── Rules ────────────────────────────────────────────────────────────

    #[Test]
    public function theActionsOfTheMatchedRulesComeBackInRuleOrder(): void
    {
        $skip = AdaptationAction::skipStage('analytics');
        $alert = AdaptationAction::alert('Analytics is slow.');
        $control = new AdaptiveControl([
            new ThresholdRule(metric: 'processor.analytics.duration', comparison: Comparison::Above, threshold: 200.0, action: $skip),
            new ThresholdRule(metric: 'pipeline.errors.count', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::alert('Errors.')),
            new ThresholdRule(metric: 'processor.payment.success', comparison: Comparison::Below, threshold: 1.0, action: $alert),
        ]);

        self::assertSame([$skip, $alert], $control->evaluate($this->pipelineRun(analyticsMs: 250.0, paymentSucceeded: false)));
        self::assertSame([], $control->evaluate($this->pipelineRun(analyticsMs: 150.0, paymentSucceeded: true)));
    }

    #[Test]
    public function aValueEqualToTheThresholdMatchesNeitherComparison(): void
    {
        self::assertFalse(Comparison::Above->holds(value: 200.0, threshold: 200.0));
        self::assertFalse(Comparison::Below->holds(value: 200.0, threshold: 200.0));
        self::assertTrue(Comparison::Above->holds(value: 200.1, threshold: 200.0));
        self::assertTrue(Comparison::Below->holds(value: 199.9, threshold: 200.0));
        self::assertFalse(Comparison::Above->holds(value: 199.9, threshold: 200.0));
        self::assertFalse(Comparison::Below->holds(value: 200.1, threshold: 200.0));
    }

    #[Test]
    public function aRuleOnAStageThatDidNotRunDoesNotMatch(): void
    {
        $rule = new ThresholdRule(metric: 'processor.analytics.duration', comparison: Comparison::Below, threshold: 1000.0, action: AdaptationAction::alert('x'));
        $run = new PipelineRun(
            state: PayloadState::create(data: 1),
            stages: [new StageRun(stage: 'analytics', outcome: StageOutcome::Skipped, durationNs: 0)],
            durationNs: 10,
        );

        self::assertFalse($rule->matches($run));
        self::assertTrue((new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Below, threshold: 1000.0, action: AdaptationAction::alert('x')))->matches($run));
    }

    #[Test]
    public function aRunListsItsMetricsByNameAndASkippedStageListsNone(): void
    {
        $run = new PipelineRun(
            state: PayloadState::create(data: 1)->withError(new ProcessingError(stage: 'payment', type: 'RuntimeException', code: 0, message: 'x')),
            stages: [
                new StageRun(stage: 'analytics', outcome: StageOutcome::Skipped, durationNs: 0),
                new StageRun(stage: 'payment', outcome: StageOutcome::Failed, durationNs: 2_500_000),
                new StageRun(stage: 'receipt', outcome: StageOutcome::Succeeded, durationNs: 500_000),
            ],
            durationNs: 4_000_000,
        );

        self::assertSame([
            'pipeline.duration' => 4.0,
            'pipeline.state.version' => 1.0,
            'pipeline.errors.count' => 1.0,
            'processor.payment.duration' => 2.5,
            'processor.payment.success' => 0.0,
            'processor.payment.failure' => 1.0,
            'processor.receipt.duration' => 0.5,
            'processor.receipt.success' => 1.0,
            'processor.receipt.failure' => 0.0,
        ], $run->metrics());
        self::assertSame(2.5, $run->metric('processor.payment.duration'));
        self::assertNull($run->metric('processor.analytics.duration'));
    }

    #[Test]
    public function aRuleHoldsOnTheMetricsOfARunAndNotOnOneTheRunLacks(): void
    {
        $rule = new ThresholdRule(metric: 'processor.payment.failure', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::alert('x'));

        self::assertTrue($rule->holds(['processor.payment.failure' => 1.0]));
        self::assertFalse($rule->holds(['processor.payment.failure' => 0.0]));
        self::assertFalse($rule->holds(['processor.payment.success' => 1.0]));
    }

    #[Test]
    public function actionsKeepTheirKindAndTarget(): void
    {
        self::assertSame([AdaptationKind::SkipStage, 'analytics'], [AdaptationAction::skipStage('analytics')->kind, AdaptationAction::skipStage('analytics')->target]);
        self::assertSame([AdaptationKind::Alert, 'slow'], [AdaptationAction::alert('slow')->kind, AdaptationAction::alert('slow')->target]);

        $rule = new ThresholdRule(metric: 'pipeline.state.version', comparison: Comparison::Above, threshold: 3.0, action: AdaptationAction::alert('v'));
        self::assertSame(['pipeline.state.version', Comparison::Above, 3.0], [$rule->metric, $rule->comparison, $rule->threshold]);
    }

    #[Test]
    #[DataProvider('malformedRules')]
    #[Group('fail-closed')]
    public function aMalformedRuleIsRefused(string $metric, float $threshold): void
    {
        try {
            new ThresholdRule(metric: $metric, comparison: Comparison::Above, threshold: $threshold, action: AdaptationAction::alert('x'));
            self::fail('The rule was accepted.');
        } catch (InvalidRuleException $error) {
            self::assertSame(FrameworkCode::InvalidRule, $error->errorCode);
            self::assertSame(
                is_finite($threshold) ? '[FW_9360] A threshold rule names a metric of ARFA 1.3 §9.2 that a pipeline run reports.' : '[FW_9360] A threshold rule has a finite threshold.',
                $error->getMessage(),
            );
        }
    }

    /** @return iterable<string, array{string, float}> */
    public static function malformedRules(): iterable
    {
        yield 'an unknown metric' => ['pipeline.memory', 1.0];
        yield 'an unknown processor metric' => ['processor.payment.latency', 1.0];
        yield 'a stage name outside the alphabet' => ['processor.Payment.duration', 1.0];
        yield 'a trailing newline' => ["pipeline.duration\n", 1.0];
        yield 'not a number' => ['pipeline.duration', NAN];
        yield 'infinite' => ['pipeline.duration', INF];
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatIsNoRuleIsRefused(): void
    {
        try {
            new AdaptiveControl([new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 1.0, action: AdaptationAction::alert('x')), 'pipeline.duration > 1']);
            self::fail('A string was taken for a rule.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidRule, $error->errorCode);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRuleBudgetIsEnforced(): void
    {
        $rule = new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 1.0, action: AdaptationAction::alert('x'));

        self::assertCount(AdaptiveControl::MAX_RULES, (new AdaptiveControl(array_fill(0, AdaptiveControl::MAX_RULES, $rule)))->rules);

        try {
            new AdaptiveControl(array_fill(0, AdaptiveControl::MAX_RULES + 1, $rule));
            self::fail('The budget was exceeded.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::TooManyRules, $error->errorCode);
            self::assertSame('[FW_9361] Adaptive control evaluates at most 32 rules after each run, so its cost per run stays bounded.', $error->getMessage());
        }
    }

    #[Test]
    public function rulesKeepTheirOrderAndLoseTheirKeys(): void
    {
        $first = new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 1.0, action: AdaptationAction::alert('1'));
        $second = new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 2.0, action: AdaptationAction::alert('2'));

        self::assertSame([$first, $second], (new AdaptiveControl(['slow' => $first, 'slower' => $second]))->rules);
    }

    // ── Adaptation ───────────────────────────────────────────────────────

    #[Test]
    public function skipActionsReconfigureTheNextPipelineAndAlertsChangeNothing(): void
    {
        $pipeline = new StatePipeline([Stage::data('increment', static fn(int $n): int => $n + 1), Stage::data('analytics', static fn(int $n): int => $n * 100)]);
        $control = new AdaptiveControl([]);

        $next = $control->adapt($pipeline, [AdaptationAction::alert('slow'), AdaptationAction::skipStage('analytics')]);

        self::assertSame(['analytics'], $next->skipped);
        self::assertSame([], $pipeline->skipped);
        self::assertSame($pipeline, $control->adapt($pipeline, [AdaptationAction::alert('slow')]));
        self::assertSame(2, $next->run(PayloadState::create(data: 1))->state->data);
    }

    #[Test]
    #[Group('fail-closed')]
    public function skippingAStageThePipelineDoesNotHaveIsRefused(): void
    {
        try {
            (new AdaptiveControl([]))->adapt(new StatePipeline([]), [AdaptationAction::skipStage('analytics')]);
            self::fail('An unknown stage was skipped.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::UnknownStage, $error->errorCode);
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function pipelineRun(float $analyticsMs, bool $paymentSucceeded): PipelineRun
    {
        return new PipelineRun(
            state: PayloadState::create(data: 1),
            stages: [
                new StageRun(stage: 'analytics', outcome: StageOutcome::Succeeded, durationNs: (int) ($analyticsMs * 1_000_000)),
                new StageRun(stage: 'payment', outcome: $paymentSucceeded ? StageOutcome::Succeeded : StageOutcome::Failed, durationNs: 1_000),
            ],
            durationNs: 400_000_000,
        );
    }
}
