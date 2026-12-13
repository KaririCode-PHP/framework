# ADR-018: The Asynchronous Pipeline, on kariricode/contract's Promise Port

## Status

Accepted — V4.5.0

## Date

2026-12-13

## Context

ADR-017 plans the Reactive level of ARFA 1.3 in steps. Step 1 is done:
kariricode/contract 2.16.0 adds the promise port `Async\Promise` and
`Async\PromiseFactory` (its ADR-013), and kariricode/async 4.3.0
implements it on its event loop and binds the factory in its provider
(its ADR-010). Step 2 is this package's: the pipeline of Algorithm 2
against that port, next to `StatePipeline`, with the three error
strategies acting on the chain, and an asynchronous `observe`.

Algorithm 2 (ARFA 1.3 §4.3.2) starts from a future resolved with the
initial state and chains each processor with `flatMap`: a processor
returns a future of the next state, `map` records the stage's metrics,
and `recover` applies the strategy (FailFast fails the future,
Accumulate resolves it with the error added, Custom asks the handler).
The runtime must give a future that resolves once, composes and
propagates errors.

This package cannot require kariricode/async or any event loop
(ADR-003): the chain can only be typed against the port.

## Decision

- `Pipeline\AsyncPipeline(StatePipeline $pipeline, PromiseFactory $promises)`
  runs the stages, the strategy and the skipped stages of a
  `StatePipeline` by Algorithm 2. `run(PayloadState)` returns a
  `Promise<PipelineRun>` before any stage runs, and the promise fulfills
  with the `PipelineRun` the synchronous run returns.
- A stage may return the next state or a promise of it, which the chain
  adopts. The stage runs inside a handler, so a stage that throws and a
  stage whose promise rejects are the same failure.
- An `Exception` goes to `StatePipeline::recover()`, now public, so both
  algorithms decide alike: FailFast rejects with 9343 carrying the state
  with the error added; Accumulate adds the error and the next stage runs;
  Custom asks the handler. A rejection the strategy does not recover, 9343,
  9344 for a stage that settles with no state, or an `Error`, passes the
  remaining stages without running them (Promises/A+ 2.2.7.4). An `Error`
  is a defect, and the promise rejects with it unchanged, as Algorithm 1
  lets it reach the caller.
- The measurements are those of Algorithm 1, in the same types. A stage's
  duration runs from its call until its promise settles and the pipeline's
  handler runs; the run's ends when its last stage settles; a skipped stage
  takes no time; an empty pipeline fulfills with a run of no time.
- `Flow::runAsync(input, promises, metadata = [])` prepares the input and
  creates the state at once, runs the pipeline by Algorithm 2, and lets
  adaptive control evaluate the run when it settles, so the promise
  fulfills with the `FlowResult` `run()` returns, `$next` included. It
  never throws: whatever `run()` would throw, the promise rejects with.
- `FlowEdge::handleAsync(request, promises)` decodes at once, runs the flow
  on promises, and once the result settles runs `observe`, then `encode`,
  whose promise is adopted. This is the asynchronous `observe` of ADR-017.
  It never throws either.
- composer.json requires kariricode/contract `^2.16` and suggests
  kariricode/async `^4.3`, whose provider binds the port. The event loop
  is the application's.
- The package keeps declaring ARFA 1.3 level 1. Level 2 also asks for
  non-blocking drivers and a way to detect a blocking call (steps 3 and 4
  of ADR-017), and the Specification (§4) lets a component declare only
  the level its own code needs.
- Psalm 6.19 binds `TNext` of `then()` both to `T` and to `Promise<T>`
  when a handler returns `Promise<T>`, and reports the bounds as
  incompatible. `psalm.xml` suppresses `InvalidArgument` for the arguments
  of `Promise::then` only, as a documented tool limitation; PHPStan infers
  `TNext = T` and checks every call.

## Consequences

### Positive

- One flow definition runs synchronously on PHP-FPM and on promises on an
  event loop; the stages, the strategy, the preparation and the rules do
  not change (ARFA 1.3 P4).
- An application on kariricode/async passes its container's
  `PromiseFactory` and gets Algorithm 2; another loop can implement the
  port and do the same.
- One more requirement only, kariricode/contract `^2.16`.

### Negative

- A stage on a blocking driver blocks the loop the chain runs on, and
  nothing reports it yet (ADR-017, step 3).
- Each stage takes several turns of the loop (the call, the record, the
  adoption) that `run()` does not pay; a flow with no I/O to wait on is
  cheaper on `run()`.
- A stage's duration includes the time its promise waited on the loop, so
  it does not compare one to one with Algorithm 1's.
- One Psalm issue is suppressed for the arguments of one method.

## Alternatives Considered

- **An `AsyncPipeline` with its own stages and strategy.** Rejected: it
  would repeat `StatePipeline`'s checks (9341, 9342, 9345), and adaptive
  control reconfigures a `StatePipeline`; composing keeps one definition.
- **A separate `AsyncFlow`.** Rejected: `FlowResult::$next` is a `Flow`,
  so a second flow type needs a second result type for the same
  definition.
- **A stage type for promises.** Rejected: a stage already returns `mixed`,
  and adoption covers a state and a promise of one.
- **`runAsync()` throwing at once for what it detects at once (9330,
  9332, a failing preparation phase).** Rejected: a caller would handle
  two error channels for one call.
- **Handlers typed to return `mixed` for Psalm.** Rejected: it would hide
  the type from PHPStan too.
- **Require kariricode/async.** Rejected by ADR-003.

## References

- ADR-003, ADR-015, ADR-016, ADR-017.
- ARFA 1.3 §4.3.2 (Algorithm 2), §6.3, §9.2.
- Promises/A+ 1.1, sections 2.2.4, 2.2.7 and 2.3.
- kariricode/contract ADR-013; kariricode/async ADR-010.
- KaririCode Specification 4.6.0 §4 and §31.
