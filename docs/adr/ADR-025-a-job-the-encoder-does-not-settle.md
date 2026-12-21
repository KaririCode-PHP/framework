# ADR-025: A Job the Encoder Does Not Settle

## Status

Accepted — Unreleased (amends the Queue bullet of ADR-022)

## Date

2026-12-21

## Context

`FlowJobHandler` dropped the answer of its edge's encoder, "since a job
answers no one", and left to the application to pass
`FlowJobHandler::settle(...)`, the encoder that throws for a rejected run
(ADR-022). An encoder written for another protocol returns a rejection
instead: `static fn(FlowResult $result): array => ...` answers `[]` or a
list of errors. The handler dropped that too, so the queue recorded as
completed a job whose input the flow had refused: no failure, no entry in
the dead-letter queue, and the job gone. On 6.3.2, a rejected job behind an
encoder that returns `[]` gives `success: true` and an empty dead-letter
queue.

The sibling adapters already refuse a wrong answer: `FlowCommand` with 9370
and `FlowService` with 9372.

## Decision

- **An answer other than `null` fails the job, closed** (Specification
  §8.3): `JobNotSettledException` (9374, Configuration), with the type the
  encoder answered.
- **It is the cause of the queue's `PermanentFailureException`**, as 9371
  is. The flow has already run, and a `JobQueue` without `RetryMiddleware`
  retries any other failure up to `maxRetries`: a bare 9374 would run the
  stages, and their effects, again for a defect no retry can fix. The job
  goes to the dead-letter queue at once, with the message of 9374 as the
  reason.
- **`FlowJobHandler::forFlow(flow, decode)`** builds the handler with
  `settle(...)` already in place, so the common case has no encoder to get
  wrong. An edge with metadata or an observer uses the constructor.

## Consequences

### Positive

- A rejected job cannot be recorded as completed.

### Negative

- An encoder that answered a value for a *completed* run was harmless, and
  now fails the job although its flow ran. Such an encoder has to return
  `null`; the handler cannot tell the two apart, since it sees the answer
  and not the run. The dead-letter queue then holds a job whose effects
  happened: fix the encoder, and do not replay the job blindly.

## Alternatives Considered

- **A second template on `FlowEdge` for the answer**
  (`FlowEdge<QueueDelivery, null>`), so static analysis finds the encoder.
  Rejected for this release: tried on this package with the default
  `@template TAnswer = mixed`, both PHPStan 2.3.7 and Psalm 6.19.1 reported
  the existing `FlowEdge<X>` annotations and the edges passed to them, so
  every consumer's analysis would break; and an application without static
  analysis would still lose the job.
- **Failing only when the run was rejected.** Rejected: the handler would
  have to rebuild the edge around the encoder to see the result, for a
  rule, "settle with null or throw", that is simpler to state and to check.
- **Ignoring the encoder and settling every job itself.** Rejected: an
  application's encoder may throw a failure of its own for a rejection.

## References

- ADR-019, ADR-022; KaririCode Specification 4.8.1 §8.3, §8.4.
- kariricode/queue ADR-008, ADR-018.
