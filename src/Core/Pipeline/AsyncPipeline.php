<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

use KaririCode\Contract\Async\Promise;
use KaririCode\Contract\Async\PromiseFactory;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\NotAStateException;
use Throwable;

// ── Pipeline: AsyncPipeline ──────────────────────────────────────────
// ARFA's asynchronous pipeline: a pipeline's stages chained on
// promises, under the same strategy, with the same measurements.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs a StatePipeline by Algorithm 2 of ARFA 1.3 §4.3.2 instead of
 * Algorithm 1: run() starts from a promise resolved with the state and
 * chains each stage on the one before it, so a stage may return the next
 * state or a promise of it, which the chain adopts, and run() returns
 * before any stage runs. The promise fulfills with the PipelineRun the
 * synchronous run would return. The strategy acts on the chain: when a
 * stage throws an Exception, or its promise rejects with one,
 * StatePipeline::recover() decides, so FailFast rejects with the refusal
 * as it was thrown, or with FlowException 9343 carrying the state with the
 * error added for a failure (ADR-026), Accumulate
 * adds the error and the next stage runs, and Custom asks the handler. A
 * rejection the strategy does not recover passes the remaining stages
 * without running them (Promises/A+ 2.2.7.4): 9343, 9344 for a stage that
 * settles with something other than a state, and an Error, a defect the
 * promise rejects with unchanged. The promises come from kariricode/contract's
 * port, so the pipeline runs on any event loop that implements it,
 * kariricode/async's among them, and this package requires none
 * (ADR-003, ADR-018).
 *
 * Preconditions: the factory's promises run their handlers on the loop
 * that runs the chain; a stage returns a state or a promise of one.
 *
 * Thread-safety: immutable; one pipeline may run any number of states at
 * once on one loop, each run on a chain of its own.
 *
 * Side effects: whatever the stages do, on the loop that runs the
 * handlers; hrtime() is read when a stage starts and when it settles, so a
 * stage's duration includes the time its promise waited on the loop, and
 * the run's duration ends when its last stage settles.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Async\Promise;
 * use KaririCode\Contract\Async\PromiseFactory;
 * use KaririCode\Framework\Core\Pipeline\AsyncPipeline;
 * use KaririCode\Framework\Core\Pipeline\PipelineRun;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * final class Settled implements Promise
 * {
 *     public function __construct(private mixed $value) {}
 *
 *     public function then(?callable $onFulfilled = null, ?callable $onRejected = null): Promise
 *     {
 *         $next = $onFulfilled($this->value);
 *
 *         return $next instanceof Promise ? $next : new self($next);
 *     }
 * }
 *
 * // stands in for the promise factory of the application's event loop
 * $promises = new class implements PromiseFactory {
 *     public function resolved(mixed $value): Promise
 *     {
 *         return new Settled($value);
 *     }
 *
 *     public function rejected(Throwable $reason): Promise
 *     {
 *         throw $reason;
 *     }
 * };
 * $pipeline = new StatePipeline([Stage::data('tax', static fn(int $cents): int => $cents + 99)]);
 * $total = 0;
 * (new AsyncPipeline($pipeline, $promises))->run(PayloadState::create(990))->then(
 *     static function (PipelineRun $run) use (&$total): void {
 *         $total = $run->state->data;
 *     },
 * );
 *
 * assert($total === 1089);
 * ```
 *
 * References: ADR-015, ADR-017, ADR-018; ARFA 1.3 §4.3.2 (Algorithm 2),
 * §6.3, §9.2; Promises/A+; kariricode/contract ADR-013.
 *
 * @api
 */
final readonly class AsyncPipeline
{
    public function __construct(
        public StatePipeline $pipeline,
        public PromiseFactory $promises,
    ) {}

    /**
     * Chains every stage over `$state`, in order, and returns before the
     * first one runs.
     *
     * @return Promise<PipelineRun> rejected with FlowException 9343 when a stage fails and the strategy halts, with what a stage refused, as it was thrown, when the strategy halts (ADR-026), with 9344 when a stage settles with no state, or with the Error a stage raised
     */
    public function run(PayloadState $state): Promise
    {
        $started = self::now();
        $chain = $this->promises->resolved(new PipelineRun(state: $state, stages: [], durationNs: 0));

        foreach ($this->pipeline->stages as $stage) {
            $chain = in_array(needle: $stage->name, haystack: $this->pipeline->skipped, strict: true)
                ? $chain->then(static fn(PipelineRun $run): PipelineRun => self::record(run: $run, state: $run->state, stage: new StageRun(stage: $stage->name, outcome: StageOutcome::Skipped, durationNs: 0), started: $started))
                : $chain->then(fn(PipelineRun $run): Promise => $this->step(stage: $stage, run: $run, started: $started));
        }

        return $chain;
    }

    // ── Execution ────────────────────────────────────────────────────────

    /**
     * Runs `$stage` inside a handler, so a throw rejects like a rejected
     * promise does, and records how it settled.
     *
     * @return Promise<PipelineRun>
     */
    private function step(Stage $stage, PipelineRun $run, int $started): Promise
    {
        $begun = self::now();

        return $this->promises->resolved($run->state)
            ->then(static fn(PayloadState $state): mixed => ($stage->step)($state))
            ->then(
                static fn(mixed $next): PipelineRun => $next instanceof PayloadState
                    ? self::record(run: $run, state: $next, stage: new StageRun(stage: $stage->name, outcome: StageOutcome::Succeeded, durationNs: self::now() - $begun), started: $started)
                    : throw NotAStateException::returnedBy($stage->name, get_debug_type($next)),
                fn(Throwable $error): PipelineRun => $error instanceof \Exception
                    ? self::record(run: $run, state: $this->pipeline->recover(stage: $stage->name, state: $run->state, error: $error), stage: new StageRun(stage: $stage->name, outcome: StageOutcome::Failed, durationNs: self::now() - $begun), started: $started)
                    : throw $error,
            );
    }

    /** The run so far with `$stage` added and `$state` as its state; its duration ends now. */
    private static function record(PipelineRun $run, PayloadState $state, StageRun $stage, int $started): PipelineRun
    {
        return new PipelineRun(state: $state, stages: [...$run->stages, $stage], durationNs: self::now() - $started);
    }

    private static function now(): int
    {
        return (int) hrtime(true);
    }
}
