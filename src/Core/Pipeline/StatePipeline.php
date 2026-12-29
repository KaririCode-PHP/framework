<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

use Closure;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\ProcessingError;
use KaririCode\Framework\Exception\DuplicateStageException;
use KaririCode\Framework\Exception\ErrorHandlerMismatchException;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\NotAStateException;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Exception\UnknownStageException;

// ── Pipeline: StatePipeline ──────────────────────────────────────────
// ARFA's synchronous pipeline: stages in order over immutable state,
// with an error strategy and the measurements of every run.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs Algorithm 1 of ARFA 1.3 §4.3.2: each stage receives the state the
 * one before it returned, in the order listed, and run() returns a
 * PipelineRun with the final state and the duration and outcome of every
 * stage. When a stage throws an Exception, the strategy decides: FailFast
 * (the default) halts with what a stage refused, as it was thrown
 * (ADR-026), or, for a failure, with FlowException 9343, which carries the state
 * with the error added; Accumulate adds the error and runs the next
 * stage; Custom asks the handler for an ErrorAction. An Error (a
 * TypeError, a failed assertion) is a defect, not a processing error,
 * and reaches the caller unchanged under every strategy. A stage that
 * returns something other than a state stops the run with 9344. The
 * pipeline is immutable: skipping() returns a pipeline that skips a stage
 * on later runs, which is how adaptive control reconfigures it (ARFA 1.3
 * §9.3), and every run of one pipeline walks the same stages.
 * AsyncPipeline runs the same stages, strategy and skipped stages by
 * Algorithm 2, on promises (ADR-018).
 *
 * Preconditions: stage names are unique; the Custom strategy has a
 * handler and the other two have none.
 *
 * Thread-safety: immutable; one pipeline may run any number of states,
 * one after the other or at once, when its stages hold no state of
 * their own.
 *
 * Side effects: whatever the stages do; hrtime() is read around each.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $pipeline = new StatePipeline([
 *     Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990]),
 *     Stage::data('shipping', static fn(array $order): array
 *         => [...$order, 'total' => $order['total'] + 500]),
 * ]);
 * $run = $pipeline->run(PayloadState::create(['quantity' => 2]));
 *
 * assert($run->state->data['total'] === 2480 && $run->state->version === 3);
 * ```
 *
 * References: ADR-015, ADR-018; ARFA 1.3 §4.1 (Axiom 4.1.2), §4.3
 * (Algorithm 1, Definition 4.3.1), §4.4 (Theorems 4.4.2, 4.4.3), §9.2;
 * Spec V4.3.3 §8.3.
 *
 * @api
 */
final readonly class StatePipeline
{
    /** @var list<Stage> */
    public array $stages;

    public ErrorStrategy $strategy;

    /** @var Closure(ProcessingError): ErrorAction */
    public Closure $decide;

    /** @var list<string> each skipped stage once, in the order it was first skipped */
    public array $skipped;

    /**
     * @param list<Stage> $stages run in this order
     * @param (Closure(ProcessingError): ErrorAction)|null $handler the Custom strategy's decision, and only its
     * @param list<string> $skipped names of stages to leave out of each run; a name given twice is kept once
     *
     * @throws FlowConfigurationException 9341 for a stage listed twice, 9342 for a handler given to the wrong strategy, 9345 for a skipped stage the pipeline does not have
     */
    public function __construct(array $stages, ErrorStrategy $strategy = ErrorStrategy::FailFast, ?Closure $handler = null, array $skipped = [])
    {
        $this->stages = self::unique($stages);
        $this->strategy = $strategy;
        $this->decide = self::decision($strategy, $handler);
        $this->skipped = array_values(array_unique($this->known($skipped)));
    }

    /**
     * The same pipeline, with `$stage` skipped on every later run.
     *
     * @throws FlowConfigurationException 9345 when the pipeline has no such stage
     */
    public function skipping(string $stage): self
    {
        return new self(
            stages: $this->stages,
            strategy: $this->strategy,
            handler: $this->strategy === ErrorStrategy::Custom ? $this->decide : null,
            skipped: [...$this->skipped, $stage],
        );
    }

    /**
     * Runs every stage over `$state`, in order.
     *
     * @throws FlowException 9343 when a stage fails and the strategy halts, 9344 when a stage returns no state
     * @throws \Exception    what a stage refused, as it was thrown, when the strategy halts
     */
    public function run(PayloadState $state): PipelineRun
    {
        $started = self::now();
        $current = $state;
        $runs = [];

        foreach ($this->stages as $stage) {
            [$current, $run] = $this->step($stage, $current);
            $runs[] = $run;
        }

        return new PipelineRun(state: $current, stages: $runs, durationNs: self::now() - $started);
    }

    /**
     * What the strategy makes of `$error`, raised by `$stage` over
     * `$state`: the state with the error added (Continue), the state
     * unchanged (Skip), or a halted run (Halt). A refusal, an exception
     * whose family is a fault of the caller, halts it as it was thrown, so
     * every protocol answers it by its family; any other one halts it
     * inside FlowException 9343, which carries the state with the error
     * added (ADR-026). Both algorithms of
     * ARFA 1.3 §4.3.2 recover through it, so StatePipeline and
     * AsyncPipeline decide alike.
     *
     * @throws FlowException 9343 when the strategy halts on a failure
     * @throws \Exception    `$error` itself when the strategy halts on a refusal
     */
    public function recover(string $stage, PayloadState $state, \Exception $error): PayloadState
    {
        $failure = ProcessingError::of(stage: $stage, error: $error);

        return match (($this->decide)($failure)) {
            ErrorAction::Continue => $state->withError($failure),
            ErrorAction::Skip => $state,
            ErrorAction::Halt => throw StageFailedException::unlessRefused(stage: $stage, state: $state->withError($failure), error: $error),
        };
    }

    // ── Execution ────────────────────────────────────────────────────────

    /**
     * @return array{PayloadState, StageRun}
     *
     * @throws FlowException 9343, 9344
     */
    private function step(Stage $stage, PayloadState $state): array
    {
        if (in_array(needle: $stage->name, haystack: $this->skipped, strict: true)) {
            return [$state, new StageRun(stage: $stage->name, outcome: StageOutcome::Skipped, durationNs: 0)];
        }

        $started = self::now();

        try {
            /** @var mixed $next what the stage returned, checked below; Psalm reports a mixed assignment that no @var declares (E-077). */
            $next = ($stage->step)($state);
        } catch (\Exception $error) {
            $recovered = $this->recover(stage: $stage->name, state: $state, error: $error);

            return [$recovered, new StageRun(stage: $stage->name, outcome: StageOutcome::Failed, durationNs: self::now() - $started)];
        }

        if (!$next instanceof PayloadState) {
            throw NotAStateException::returnedBy($stage->name, get_debug_type($next));
        }

        return [$next, new StageRun(stage: $stage->name, outcome: StageOutcome::Succeeded, durationNs: self::now() - $started)];
    }

    // ── Assembly ─────────────────────────────────────────────────────────

    /**
     * @param list<Stage> $stages
     *
     * @return list<Stage>
     *
     * @throws FlowConfigurationException 9341
     */
    private static function unique(array $stages): array
    {
        $names = [];

        foreach ($stages as $stage) {
            if (isset($names[$stage->name])) {
                throw DuplicateStageException::listedTwice($stage->name);
            }

            $names[$stage->name] = true;
        }

        return $stages;
    }

    /**
     * @param (Closure(ProcessingError): ErrorAction)|null $handler
     *
     * @return Closure(ProcessingError): ErrorAction
     *
     * @throws FlowConfigurationException 9342
     */
    private static function decision(ErrorStrategy $strategy, ?Closure $handler): Closure
    {
        return match ($strategy) {
            ErrorStrategy::FailFast => $handler === null ? static fn(): ErrorAction => ErrorAction::Halt : throw ErrorHandlerMismatchException::handlerWithoutCustom(),
            ErrorStrategy::Accumulate => $handler === null ? static fn(): ErrorAction => ErrorAction::Continue : throw ErrorHandlerMismatchException::handlerWithoutCustom(),
            ErrorStrategy::Custom => $handler ?? throw ErrorHandlerMismatchException::customWithoutHandler(),
        };
    }

    /**
     * @param list<string> $skipped
     *
     * @return list<string>
     *
     * @throws FlowConfigurationException 9345
     */
    private function known(array $skipped): array
    {
        $names = array_map(static fn(Stage $stage): string => $stage->name, $this->stages);

        foreach ($skipped as $name) {
            if (!in_array(needle: $name, haystack: $names, strict: true)) {
                throw UnknownStageException::toSkip($name);
            }
        }

        return $skipped;
    }

    private static function now(): int
    {
        return (int) hrtime(true);
    }
}
