# ADR-015: The Kernel Implements the ARFA 1.3 Core

## Status

Accepted — V4.2.0 (the new types are `@experimental` until reviewed); reviewed and promoted to `@api` in V4.4.0 (ADR-016)

Amended in V4.3.0: `Preparation` also reads the result contracts of
kariricode/contract 2.13 (contract ADR-010) from its phases.

## Date

2026-12-12

## Context

The package declares ARFA 1.3 level 1 (Core). ARFA 1.3 §6.2 lists what
the Core level requires: a PayloadState with invariants I1 to I4, the
synchronous pipeline of Algorithm 1, the DPO pattern and protocol
abstraction for request and response protocols; adaptive control per
request, observability per execution and a configurable retention policy
are recommended. ARFA 1.3 §13.2 names the KaririCode Framework as its
reference implementation.

A survey of the 65 repositories of KaririCode-PHP (2026-12-12: 55
public, 50 of them with PHP sources, and 10 private, two of them with
code) found no PayloadState, retention policy, state transition, error
strategy, DPO gateway or threshold rule in any of them. The 4.0.1
tarball had a PayloadState in this package (`Framework\Core\State`), and
4.1.0 withdrew it with the rest of the tarball (ADR-007, ADR-009). The
other parts of ARFA exist in their own packages and stay there:

| ARFA part | Where it lives |
| --- | --- |
| Protocol abstraction (§7) | kariricode/router's `NormalizedRequest` and `RequestNormalizer`, with the normalizers of kariricode/http, grpc, graphql and websocket |
| DPO phases (§5.3) | kariricode/sanitizer, kariricode/validator and kariricode/transformer, over kariricode/property-inspector |
| Resilience (§8) | kariricode/circuit-breaker, kariricode/rate-limiter, kariricode/processor-pipeline's decorators |
| Observability (§10) | kariricode/observability |
| Reactive and Full levels (§6.3, §6.4) | kariricode/async, kariricode/eventloop, kariricode/runtime |

### Prior Art

- ARFA 1.3 Appendix C, the PHP 8.4 sketch of PayloadState and of the Core
  pipeline, and Appendix D, the Core conformance checklist.
- kariricode/processor-pipeline: immutable pipelines over values, not
  over PayloadState, failing closed by default.
- Scott Wlaschin, railway-oriented programming: the Accumulate strategy
  keeps processing on the failure track.

## Decision

- The package implements the Core-level parts no other package has. Its
  one new dependency is psr/clock, the PSR-20 interface, which ADR-003
  admits as it admits the PSR-7 and PSR-15 interfaces:
  - `State\`: `PayloadState` (create, transform, withError, revertTo,
    withoutHistory, hasIntactHistory), `StateTransition`,
    `RetentionPolicy` (full, bounded, sampled, disabled; `sealedWith()`),
    `RetentionMode`, `TransitionMeta`, `HistoryProtection`,
    `ProcessingError` and the internal `SystemClock`.
  - `Pipeline\`: `StatePipeline` (Algorithm 1), `Stage`, `ErrorStrategy`
    (FailFast by default), `ErrorAction`, and the per-run measurements
    `PipelineRun`, `StageRun` and `StageOutcome`.
  - `Preparation\`: `Preparation` (Algorithm 3: sanitize, validate,
    transform and construct, in that order, the last two only when
    validation returned no error), `PreparationResult` and
    `PreparationError`.
  - `Adaptive\`: `AdaptiveControl` (Algorithm 6, once per run, at most 32
    rules), `ThresholdRule`, `Comparison`, `AdaptationAction` and
    `AdaptationKind`.
  - `Flow\`: `Flow` (steps 2 to 10 of §3.3) and `FlowResult`, whose
    `$next` carries adaptation forward as a value.
  - `Http\FlowHandler`: steps 1, 11 and 13 over PSR-15. A decode closure turns
    the request into the flow's input and an encode closure turns the
    `FlowResult` into the response, so the protocol stays in closures
    (P4) and the kernel takes no PSR-17 factory.
- Stages and phases are closures. A stage needs no interface, and the
  package keeps declaring no contract of its own for components
  (ADR-003); the DPO phases call the attribute processors of the
  components the application installs.
- The hash is the SHA-256 of `serialize()` of the data and is computed
  for every new version, reversions included, so invariant I4 holds by
  construction. Data that does not serialize is refused (9332).
- Time comes from a PSR-20 clock, the system clock when none is given:
  `timestamp` is nanoseconds since the Unix epoch, at the microsecond
  precision PHP reads the wall clock with, so a history is comparable
  across processes and a test or a replay can fix the time. Durations
  stay on `hrtime()`, which is monotonic.
- The Sampled predicate receives a `TransitionMeta` (version, timestamp,
  whether it is a reversion), as ARFA 1.3 §4.2.1 defines it: what a
  history keeps never depends on the data it keeps.
- ARFA 1.3 §12.5 requires field-level encryption of sensitive history
  entries. `RetentionPolicy::sealedWith(HistoryProtection)` applies the
  application's `seal` to every snapshot before the history keeps it and
  its `unseal` when `revertTo()` or `hasIntactHistory()` reads it back.
  The functions and their keys stay with the application (ext-sodium, a
  KMS), so the package takes no cryptographic dependency; a key per
  entity purges that entity's histories when it is deleted.
- An `Exception` thrown by a stage is a processing error that the
  strategy handles; an `Error` is a defect and reaches the caller under
  every strategy.
- Adaptive control applies `SkipStage` and returns `Alert`. The other
  actions of §9.3 change what other packages own (the circuit breaker,
  the worker pool, the cache strategy) and are theirs. Conditions are the
  two a single run decides, Above and Below; windowed conditions need
  metrics kept across requests, which is level 3.
- Codes 9330–9369 of block FW: the state 9330–9339, the pipeline
  9340–9349, the preparation 9350–9359, the adaptive control 9360–9369.
  Setup errors are `FlowConfigurationException` (Configuration family),
  apart from the kernel's `ConfigurationException`; failures while a flow
  runs are `FlowException` (Runtime family).
- At level 1, `FlowResult::$next` serves the next input of the same
  request. No action restores a skipped stage, so a flow kept across
  requests in a worker stays reconfigured; adaptation across requests,
  with a restoring action and hysteresis, belongs to level 3 (§6.4).
  `FlowHandler` therefore runs the flow it was built with for every
  request and drops `$next` with the request.
- Every new type is `@experimental` in 4.2.0: public and documented,
  outside the compatibility promise (Spec 4.6 §32.3) until the API is
  reviewed and promoted to `@api`.

## Consequences

### Positive

- An application on this package meets the Core-level checklist of ARFA
  1.3 Appendix D, measured by the suites: immutability, monotonic
  versions, the hash chain under full retention, the three error
  strategies, the DPO order and per-execution metrics.
- The flow is the same for every protocol: decoding and encoding stay
  with the protocol packages.
- Adaptation never mutates shared state: a reconfigured flow is a new
  value, safe under worker runtimes.

### Negative

- The package grows from ten source files to thirty-eight, and is no
  longer the kernel alone.
- The data in a pipeline is dynamically typed: stages receive `mixed`
  and narrow it themselves.
- Hashing serializes the data on every version: O(size of the data) per
  transform, which ARFA 1.3 §11.2 lists as O(1). A bounded or disabled
  retention limits the memory of the history, not the cost of the hash;
  [The cost of the ARFA core](../explanation/the-cost-of-the-arfa-core.md)
  measures it, and choosing the hash is a question for ARFA 1.4.
- A component that wants to depend on PayloadState (an asynchronous
  state at level 2, for example) would depend on the framework; the State
  namespace then moves to a package of its own, which is a major version
  of this one.

## Alternatives Considered

- **A separate package for the ARFA core:** cleaner for components that
  need PayloadState, but no component needs it today, and ARFA names
  the framework as its reference implementation. The move stays open, as
  above.
- **PayloadState in kariricode/processor-pipeline:** that package
  processes values with registered processors; making its pipeline
  stateful would change every consumer of the contract's `Processor`.
- **Interfaces for stages and phases:** an interface in this package is
  a contract for others to implement (ADR-003); in kariricode/contract
  it would wait on a release of the contract. Closures need neither.
- **Generic types on PayloadState:** precise for one state, but a
  pipeline's data changes type from stage to stage, and invariant
  templates rejected ordinary closures at every stage.

## References

- ARFA 1.3 §3.3, §3.4, §3.5, §4 (Axioms 4.1.1–4.1.3, Algorithms 1 and 7,
  Theorems 4.4.1–4.4.5), §5 (Algorithm 3), §6.2, §9 (Algorithm 6), §12,
  §13, Appendices C and D.
- KaririCode Specification 4.6 §3, §4, §5.1, §8.2, §8.3, §12, §32.3,
  E-012.
- ADR-003; ADR-007; ADR-009; ADR-012.
