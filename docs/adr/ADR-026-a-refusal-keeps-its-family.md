# ADR-026: A Refusal of a Stage Keeps Its Family

## Status

Accepted — 6.5.0 (amends ADR-015 and the Queue bullet of ADR-022)

## Date

2026-12-22

## Context

A stage holds the business rule, and a rule says no: the item is sold out,
does not exist, or the role does not allow it. The families of
kariricode/contract say which one it is, and every protocol answers by them:
409, 404 or 403 in `ProblemDetails`, an exit code on the console, a retry or
the dead-letter queue in kariricode/queue.

`StatePipeline` put every `Exception` of a stage inside
`StageFailedException` (9343), whose family is Runtime. The answer was then
about the wrapper:

| A stage throws `NotFound` | ADR-022 and the README say | 6.4.0 does |
|---|---|---|
| HTTP | the exception arrives unchanged | 500, "The service is temporarily unavailable" |
| queue | its retry policy decides on the exception | Runtime, so the job runs again until its attempts end |

An application had to catch 9343, look at the cause and answer by hand on each
edge; the study `evidence/framework-orders` of the examples repository does
that, and the stock reservation of its ecosystem laboratory failed on it.

## Decision

- **A refusal halts the run as it was thrown.** A refusal is an `Exception`
  whose family is the caller's fault: `Category::isClientFault()` of
  kariricode/exception, which is Validation, Protocol, NotFound,
  Unauthenticated, PermissionDenied, Conflict and ResourceExhausted.
- **Any other `Exception` stays inside 9343**, with the state and the error,
  as before: Runtime, Configuration, ContainerFailure, DeadlineExceeded, and
  what has no family.
- `StageFailedException::unlessRefused()` decides, where the package may read
  the families (§31), and `StatePipeline::recover()` calls it, so FailFast, the
  `Halt` of Custom and the asynchronous pipeline do the same. Accumulate,
  Continue and Skip do not change: there the run goes on.

## Consequences

- For an item that does not exist, the same flow answers 404 on HTTP and sends
  the job to the dead-letter queue at the first attempt, with no code on the
  edges. The queue still tries again the families that may pass later:
  `Conflict` and `ResourceExhausted`.
- `catch (StageFailedException)` no longer takes a refusal, and the state of
  the halted run does not travel with one. Code that read the cause of 9343
  catches the family, or its own class, instead.
- `observeFailure` receives the refusal: `flow.runs` counts it as failed with
  the class of the refusal in `error.type`, and not `StageFailedException`.

## Alternatives Considered

- **`Failure::of()` looks at the cause of 9343.** It would answer HTTP, and
  the retry policy of the queue, which classifies by itself, would not change.
- **`StageFailedException` with the family of its cause.** A family is an
  interface, so it takes one class for each, against one class for each failure
  (ADR-019).
- **The stage returns the refusal as data.** Each edge then encodes it by
  hand, and the encoder of the queue takes a completed run for a success.

## References

- ADR-006, ADR-015, ADR-018, ADR-019, ADR-022, ADR-024.
- KaririCode Specification ADR-001 (families of failures).
