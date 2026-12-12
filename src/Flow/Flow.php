<?php

declare(strict_types=1);

namespace KaririCode\Framework\Flow;

use KaririCode\Framework\Adaptive\AdaptationAction;
use KaririCode\Framework\Adaptive\AdaptiveControl;
use KaririCode\Framework\Adaptive\ThresholdRule;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Pipeline\StatePipeline;
use KaririCode\Framework\Preparation\Preparation;
use KaririCode\Framework\State\PayloadState;
use KaririCode\Framework\State\RetentionPolicy;
use Psr\Clock\ClockInterface;

// ── Flow ─────────────────────────────────────────────────────────────
// ARFA's canonical execution, at the Core level: DPO, then state, then
// pipeline, then adaptive control, between a protocol's decode and its
// encode.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs steps 2 to 10 of ARFA 1.3 §3.3 for one decoded input: the
 * Preparation sanitizes, validates and transforms it into a DPO; a
 * rejected input returns its errors and never becomes state; a prepared
 * one becomes version 1 of a PayloadState under the retention policy,
 * runs through the pipeline, and adaptive control, when present,
 * evaluates its rules on the run and reconfigures the flow returned in
 * FlowResult::$next. Decoding the input and encoding the result belong
 * to the protocol (kariricode/router's normalizers, kariricode/http), so
 * the flow is the same for HTTP, CLI, gRPC or GraphQL (ARFA 1.3 P4).
 * Every rule that skips a stage is checked against the pipeline when the
 * flow is built, so a misspelt stage fails at boot. States read the
 * PSR-20 clock given here, the system clock by default. At ARFA level 1
 * the flow in FlowResult::$next serves the next input of the same
 * request: reusing it across requests is cross-request adaptation,
 * which ARFA 1.3 keeps for level 3 (§6.4), and no rule here brings a
 * skipped stage back, so a stage skipped once stays skipped in that
 * flow's lineage.
 *
 * Preconditions: every SkipStage action of the rules names a stage of
 * the pipeline; at level 1, FlowResult::$next does not outlive the
 * request.
 *
 * Thread-safety: immutable; adaptation produces a new flow, so a flow
 * shared by the requests of a worker never changes under them.
 *
 * Side effects: whatever the preparation phases and the stages do.
 *
 * Example:
 *
 *     $flow = new Flow(preparation: $signUp, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), control: $control);
 *     $result = $flow->run($request->getParsedBody(), ['correlation_id' => $requestId]);
 *     $result->isRejected() ? $encoder->errors($result->errors) : $encoder->state($result->run?->state);
 *
 * References: ADR-015; ARFA 1.3 §3.1, §3.3, §3.4, §3.5, §6.2, §7; Spec
 * V4.3.3 §3, §12.
 *
 * @experimental
 */
final readonly class Flow
{
    /** @throws FlowConfigurationException 9345 for a rule that skips a stage the pipeline does not have */
    public function __construct(
        public Preparation $preparation,
        public StatePipeline $pipeline,
        public RetentionPolicy $retention,
        public ?AdaptiveControl $control = null,
        public ?ClockInterface $clock = null,
    ) {
        if ($control !== null) {
            $control->adapt($pipeline, array_map(static fn(ThresholdRule $rule): AdaptationAction => $rule->action, $control->rules));
        }
    }

    /**
     * Prepares `$input`, runs it through the pipeline when it is valid,
     * and adapts the flow for the next input.
     *
     * @param array<array-key, mixed> $metadata protocol context and correlation ids for the state
     *
     * @throws FlowConfigurationException 9330 for a metadata entry that is not a non-empty string key with a scalar or null value
     * @throws FlowException 9332, 9343, 9344 or 9350, as the state, the pipeline and the preparation raise them
     */
    public function run(mixed $input, array $metadata = []): FlowResult
    {
        $prepared = $this->preparation->prepare($input);

        if ($prepared->errors !== []) {
            return FlowResult::rejected(errors: $prepared->errors, next: $this);
        }

        $run = $this->pipeline->run(PayloadState::create(data: $prepared->value, retention: $this->retention, metadata: $metadata, clock: $this->clock));
        $actions = $this->control?->evaluate($run) ?? [];

        return FlowResult::completed(run: $run, actions: $actions, next: $this->adapted($actions));
    }

    // ── Adaptive control ─────────────────────────────────────────────────

    /** @param list<AdaptationAction> $actions */
    private function adapted(array $actions): self
    {
        if ($this->control === null || $actions === []) {
            return $this;
        }

        return new self(
            preparation: $this->preparation,
            pipeline: $this->control->adapt($this->pipeline, $actions),
            retention: $this->retention,
            control: $this->control,
            clock: $this->clock,
        );
    }
}
