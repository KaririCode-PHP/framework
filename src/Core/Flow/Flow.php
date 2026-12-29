<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Flow;

use KaririCode\Contract\Async\Promise;
use KaririCode\Contract\Async\PromiseFactory;
use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Core\Pipeline\AsyncPipeline;
use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use Psr\Clock\ClockInterface;
use Throwable;

// ── Flow ─────────────────────────────────────────────────────────────
// ARFA's canonical execution, at the Core level: DPO, then state, then
// pipeline, then adaptive control, between a protocol's decode and its
// encode.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs one business operation on decoded input, the same way behind every
 * protocol (steps 2 to 10 of ARFA 1.3 §3.3). The
 * Preparation sanitizes, validates and transforms the input into a DPO; a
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
 * flow's lineage. runAsync() runs the same flow on promises: the pipeline
 * by Algorithm 2 of ARFA 1.3 §4.3.2 (AsyncPipeline), on the event loop of
 * the kariricode/contract PromiseFactory it is given (ADR-018).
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
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 *
 * $result = $flow->run(['quantity' => 2], ['correlation_id' => 'req-7']);
 *
 * assert($result->run?->state->data === ['quantity' => 2, 'total' => 1980]);
 * ```
 *
 * References: ADR-015, ADR-018; ARFA 1.3 §3.1, §3.3, §3.4, §3.5, §4.3.2,
 * §6.2, §7; Spec V4.3.3 §3, §12.
 *
 * @api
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
     * @throws \Exception what a preparation phase threw, or what a stage refused when the strategy halts (ADR-026), as it was thrown
     */
    public function run(mixed $input, array $metadata = []): FlowResult
    {
        $prepared = $this->preparation->prepare($input);

        if ($prepared->errors !== []) {
            return FlowResult::rejected(errors: $prepared->errors, next: $this);
        }

        return $this->completed($this->pipeline->run($this->state(value: $prepared->value, metadata: $metadata)));
    }

    /**
     * Does what run() does, on promises: it prepares `$input` and creates
     * the state at once, runs the pipeline by Algorithm 2 on the loop of
     * `$promises`, and returns before the first stage runs. It never
     * throws: the promise rejects with whatever run() would throw, and
     * fulfills with the FlowResult run() would return.
     *
     * @param array<array-key, mixed> $metadata protocol context and correlation ids for the state
     *
     * @return Promise<FlowResult> rejected with FlowConfigurationException 9330, FlowException 9332, 9343, 9344 or 9350, or what a preparation phase or a stage raised
     */
    public function runAsync(mixed $input, PromiseFactory $promises, array $metadata = []): Promise
    {
        try {
            $prepared = $this->preparation->prepare($input);

            if ($prepared->errors !== []) {
                return $promises->resolved(FlowResult::rejected(errors: $prepared->errors, next: $this));
            }

            $state = $this->state(value: $prepared->value, metadata: $metadata);
        } catch (Throwable $error) {
            return $promises->rejected($error);
        }

        return (new AsyncPipeline(pipeline: $this->pipeline, promises: $promises))->run($state)->then($this->completed(...));
    }

    // ── Execution ────────────────────────────────────────────────────────

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @throws FlowConfigurationException 9330
     * @throws FlowException 9332
     */
    private function state(mixed $value, array $metadata): PayloadState
    {
        return PayloadState::create(data: $value, retention: $this->retention, metadata: $metadata, clock: $this->clock);
    }

    /** The result of a run that completed: what adaptive control made of it, and the flow for the next input. */
    private function completed(PipelineRun $run): FlowResult
    {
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
