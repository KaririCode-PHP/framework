# ADR-024: A Run that Throws Is Observed

## Status

Accepted — Unreleased (amends ADR-016 and the Observability bullet of
ADR-022)

## Date

2026-12-21

## Context

`FlowEdge` and `FlowHandler` call `observe` with the `FlowResult`, after
the flow and before the encoder (ADR-016). A run that throws gives no
`FlowResult`: a stage that fails under FailFast (9343), a state that does
not serialize (9332) or a preparation phase that breaks (9350) leave
`Flow::run()` by an exception, or reject the promise of `runAsync()`, and
`observe` never ran. ADR-022 left it so on purpose: "a run that throws is
not exported here: the exception reaches the protocol, which reports it".

The protocol reports a request, a job or an exit code, not a flow. With
`flow.runs` counting only `completed` and `rejected`, a flow whose every
run failed showed no runs at all, and a failure rate could not be computed
from the metric that names the flow: on 6.3.2, a stage that throws under
FailFast behind an edge observed by `FlowTelemetry` recorded no metric.

## Decision

- **`observeFailure`**, a closure `(Throwable, request)`, joins `observe` as
  the last, optional argument of `FlowEdge` and `FlowHandler`. A run that
  returns calls `observe`, a run that throws calls `observeFailure`, and
  each run calls at most one of them, once.
- **It covers `Flow::run()` and the promise of `runAsync()` only.** A
  decoder, a metadata closure, an observer or an encoder that throws is not
  a run that failed, and is not reported as one.
- **The caller receives what the flow threw, unchanged.** The edge rethrows
  the same exception, and drops what `observeFailure` itself throws: a
  telemetry defect must not hide the failure of the run. kariricode/queue's
  retry policy and the protocols' error families decide as they did.
- **`FlowTelemetry::failed()`** is that closure. It counts the run in
  `flow.runs` with `outcome` = `failed` and `error.type`, the class of the
  exception the caller receives. OpenTelemetry's "Recording errors" asks
  for `error.type` on the operations that fail and not on the ones that
  succeed. The message is never a label (E-047), and an anonymous class is
  labelled by `get_debug_type()`, which leaves its path out.

## Consequences

### Positive

- The failure rate of a flow is a query over `flow.runs`, on every
  protocol, synchronous or on promises.
- Nothing changes for an edge built without `observeFailure`.

### Negative

- An application has two closures of `FlowTelemetry` to pass, and one that
  passes only `observe`, as every one does until now, still exports no
  failed run.
- A failed run exports no duration: `Flow` gives no measurements of a run
  that did not finish.

## Alternatives Considered

- **An interface of two methods, which `FlowTelemetry` would implement and
  the edge would take as `observe`.** One object to pass instead of two
  closures. Rejected: this package declares no interface of its own (the
  conformance suite holds it to that, ADR-003), and kariricode/contract
  cannot name a `FlowResult`.
- **A `FlowResult::failed()` handed to `observe`.** Rejected: closures
  written for a completed or a rejected run would read a third kind as one
  of the two, and count a failure as a success or a rejection.
- **Measuring inside `Flow::run()`.** Rejected by ADR-016: the flow has no
  side channel.

## References

- ADR-003, ADR-016, ADR-018, ADR-022; ARFA 1.3 §10; erratum E-047.
- OpenTelemetry semantic conventions, "Recording errors":
  https://opentelemetry.io/docs/specs/semconv/general/recording-errors/
