<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use DateTimeImmutable;
use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StageOutcome;
use KaririCode\Framework\Core\Pipeline\StageRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionMode;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Tests\Support\FrozenClock;
use KaririCode\Framework\Tests\Support\SignUp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The canonical execution of ARFA 1.3 §3.3 end to end: a DPO prepared
 * from raw input, state, the pipeline, and adaptive control carried to
 * the next input.
 */
#[CoversClass(Flow::class)]
#[CoversClass(FlowResult::class)]
final class FlowTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $persisted;

    #[\Override]
    protected function setUp(): void
    {
        $this->persisted = new \ArrayObject();
    }

    #[Test]
    public function aValidInputBecomesStateAndRunsThroughThePipeline(): void
    {
        $result = $this->flow()->run(['email' => ' ANA@EXAMPLE.COM ', 'name' => 'Ana'], ['correlation_id' => 'req-1']);

        self::assertFalse($result->isRejected());
        self::assertSame([], $result->errors);
        self::assertNotNull($result->run);

        $state = $result->run->state;
        self::assertInstanceOf(SignUp::class, $state->data);
        self::assertSame('ana@example.com', $state->data->email);
        self::assertSame(['correlation_id' => 'req-1'], $state->metadata);
        self::assertSame(2, $state->version);
        self::assertTrue($state->hasIntactHistory());
        self::assertSame(RetentionMode::Bounded, $state->retention->mode);
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
        self::assertSame([StageOutcome::Succeeded, StageOutcome::Succeeded], array_map(static fn(StageRun $stage): StageOutcome => $stage->outcome, $result->run->stages));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedInputNeverBecomesState(): void
    {
        $flow = $this->flow();
        $result = $flow->run(['email' => 'nope', 'name' => 'Ana']);

        self::assertTrue($result->isRejected());
        self::assertNull($result->run);
        self::assertSame(['email'], array_map(static fn(PreparationError $error): string => $error->field, $result->errors));
        self::assertSame([], $result->actions);
        self::assertSame($flow, $result->next);
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    public function adaptiveControlReconfiguresTheFlowForTheNextInputOnly(): void
    {
        $alert = AdaptationAction::alert('A sign-up was persisted.');
        $control = new AdaptiveControl([
            new ThresholdRule(metric: 'processor.persist.success', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::skipStage('persist')),
            new ThresholdRule(metric: 'pipeline.state.version', comparison: Comparison::Above, threshold: 1.0, action: $alert),
        ]);
        $flow = $this->flow(control: $control);

        $first = $flow->run(['email' => 'ana@example.com', 'name' => 'Ana']);

        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
        self::assertSame([AdaptationAction::class, AdaptationAction::class], array_map(static fn(AdaptationAction $action): string => $action::class, $first->actions));
        self::assertSame($alert, $first->actions[1]);
        self::assertNotSame($flow, $first->next);
        self::assertSame(['persist'], $first->next->pipeline->skipped);
        self::assertSame([], $flow->pipeline->skipped);
        self::assertSame($control, $first->next->control);
        self::assertSame($flow->preparation, $first->next->preparation);
        self::assertSame($flow->retention, $first->next->retention);
        self::assertSame($flow->clock, $first->next->clock);

        $second = $first->next->run(['email' => 'bia@example.com', 'name' => 'Bia']);

        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
        self::assertSame(StageOutcome::Skipped, $second->run?->stages[1]->outcome);
        self::assertSame([$alert], $second->actions);
        self::assertSame($first->next->pipeline->skipped, $second->next->pipeline->skipped);
    }

    #[Test]
    public function theStatesOfAFlowReadTheClockItWasGiven(): void
    {
        $result = $this->flow()->run(['email' => 'ana@example.com', 'name' => 'Ana']);

        self::assertSame(1_000_000_000_000_000_000, $result->run?->state->timestamp);
        self::assertNull((new Flow(preparation: $this->flow()->preparation, pipeline: $this->flow()->pipeline, retention: RetentionPolicy::full()))->clock);
    }

    #[Test]
    public function withoutAdaptiveControlTheFlowStaysTheSame(): void
    {
        $flow = $this->flow();

        $result = $flow->run(['email' => 'ana@example.com', 'name' => 'Ana']);

        self::assertSame($flow, $result->next);
        self::assertSame([], $result->actions);
    }

    #[Test]
    public function aRunWhoseRulesDoNotMatchKeepsTheFlow(): void
    {
        $flow = $this->flow(control: new AdaptiveControl([
            new ThresholdRule(metric: 'pipeline.errors.count', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::skipStage('persist')),
        ]));

        self::assertSame($flow, $flow->run(['email' => 'ana@example.com', 'name' => 'Ana'])->next);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRuleThatSkipsAStageThePipelineDoesNotHaveFailsWhenTheFlowIsBuilt(): void
    {
        try {
            $this->flow(control: new AdaptiveControl([
                new ThresholdRule(metric: 'pipeline.duration', comparison: Comparison::Above, threshold: 1.0, action: AdaptationAction::skipStage('persit')),
            ]));
            self::fail('The misspelt stage was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::UnknownStage, $error->errorCode);
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function flow(?AdaptiveControl $control = null): Flow
    {
        $persisted = $this->persisted;
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? strtolower(trim($value)) : $value, $raw) : $raw,
            validate: static fn(mixed $clean): array => is_array($clean) && is_string($clean['email'] ?? null) && str_contains($clean['email'], '@')
                ? []
                : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')],
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );
        $pipeline = new StatePipeline(
            stages: [
                Stage::data('normalize', static fn(SignUp $signUp): SignUp => new SignUp(email: $signUp->email, name: ucfirst($signUp->name))),
                Stage::state('persist', static function (PayloadState $state) use ($persisted): PayloadState {
                    $persisted->append($state->data instanceof SignUp ? $state->data->email : '');

                    return $state;
                }),
            ],
            strategy: ErrorStrategy::FailFast,
        );

        return new Flow(preparation: $preparation, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), control: $control, clock: new FrozenClock(new DateTimeImmutable('@1000000000')));
    }

    private static function field(mixed $fields, string $name): string
    {
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    }
}
