# ADR-022: The Integration Adapters: Console, Queue and Observability

## Status

Accepted — 6.2.0 (the first adapters ADR-021 announced)

## Date

2026-12-18

## Context

`FlowEdge` serves a flow behind any native request (ADR-016), and
ADR-021 announced an `Integration` namespace with adapters for the
components, each typed against the released package, tested against it in
CI and kept out of other majors by `conflict`. Three components already
had what an adapter needs: kariricode/console 6 (`Command`,
`InputDefinition`, `Output`, `ExitCode`, `AnsiFormatter::escape()`),
kariricode/queue 6 (`JobHandler`, `JobEnvelope`, `RetryMiddleware`,
`PermanentFailureException`) and kariricode/observability 6 (the
`Observability` facade).

Without adapters, each application wrote the same glue, with three traps
in it:

- **A command** wraps a `FlowEdge` in a `Command`, picks an exit code and
  prints the errors of the preparation. An error message is text, and
  kariricode/console reads `<error>` and other tags in what it writes, so
  a message with a `<` opens or closes a style unless it is escaped.
- **A job handler** wraps a `FlowEdge` in a `JobHandler`. A `JobQueue`
  retries any failure up to the job's `maxRetries` unless the failure is
  an `UnprocessableJobException`; its `RetryMiddleware` would stop a
  Validation failure, but only where the application adds it. Input the
  preparation rejected cannot pass on a retry, so every retry of such a job
  is wasted work before the job reaches the dead-letter queue anyway.
- **An export of the run** writes the metrics by hand in an `observe`
  closure, and the tempting labels (the field of an error, the input) are
  unbounded or carry a client's value.

`FlowEdge` also typed its closures `Closure(mixed): mixed`, so a decode
closure typed on its own request, as the docblock example of `FlowEdge`
writes one, failed PHPStan and Psalm at the levels the ecosystem runs.

### Prior Art

- kariricode/queue's ADR-003: its `Integration` bridges import an optional
  package directly, which `suggest` names and `require-dev` installs for the
  suites; the autoloader loads a bridge only when it is used, so no
  `class_exists()` guard is needed.
- Symfony's bridges, such as symfony/twig-bridge: classes typed against an
  optional package, which their composer.json lists in `require-dev` to
  test them and in `conflict` to keep out the releases they do not support;
  twig-bridge 8.2.1 conflicts with phpdocumentor/reflection-docblock
  `<5.2|>=7`, on both sides of the majors it was tested on.
- sysexits(3) (4.0BSD): `EX_DATAERR` (65), "the input data was incorrect
  in some way"; kariricode/console's `ExitCode::DataError` and its ADR-017,
  under which a command may return such a status itself.
- Hohpe and Woolf, *Enterprise Integration Patterns*, "Dead Letter
  Channel"; kariricode/queue's ADR-008 and ADR-018.
- Prometheus, "Metric and label naming": every combination of label values
  is a time series, so labels hold no unbounded values such as user IDs or
  email addresses.

## Decision

- **An `Integration` namespace, one folder per package.**
  `Integration\Console`, `Integration\Queue` and `Integration\Observability`
  import the kernel and their own package only; the conformance suite holds
  each package's namespace to its folder. A class of the namespace loads
  only where its package is installed, and the kernel never loads one
  itself.
- **`FlowEdge` is generic over the native request** (`@template
  TRequest`): decode, encode, metadata and observe are checked against the
  request they receive, and the adapters take a `FlowEdge<ConsoleCall>` or
  a `FlowEdge<QueueDelivery>`. Nothing changes at run time.
- **Console.** `FlowCommand` is a kariricode/console `Command` with a name,
  a description, an edge and an optional closure that declares its
  arguments and options; each execution hands the edge a `ConsoleCall`
  (the input and the output). `FlowCommand::report()` is the encoder a
  command needs: `ExitCode::Success` for a completed run; for a rejected
  one, each error of the preparation on a line of its own, its field and
  message escaped with `AnsiFormatter::escape()`, and `ExitCode::DataError`
  (65), which the console passes on under either `ExitCodePolicy`. An
  encoder that answers anything but an `ExitCode` is the application's
  defect: `NotAnExitCodeException` (9370, Configuration), with the type it
  answered as data. What a stage throws reaches the console's
  `Application`, whose policy gives the exit code. (Since ADR-027, a
  refusal is an answer of the command, with the code of its family.)
- **Queue.** `FlowJobHandler` is a kariricode/queue `JobHandler`; each job
  hands the edge a `QueueDelivery` (the job and its envelope), and the
  encoder's answer is dropped. `FlowJobHandler::settle()` is the encoder a
  handler needs: `null` for a completed run; for a rejected one, the
  queue's `PermanentFailureException` with a `JobRejectedException` (9371,
  Validation) as its cause, which carries the job's identifier and the
  errors as data. The queue then sends the job to the dead-letter queue at
  once, with or without `RetryMiddleware`, and records the cause's message
  as the reason. What a stage throws reaches the queue unchanged, and its
  retry policy decides. (True since ADR-026, and for a refusal: a failure
  arrives as the cause of 9343.)
- **Observability.** `FlowTelemetry`, passed as the observe closure of a
  `FlowEdge` or a `FlowHandler`, records each run under the flow's name:
  `flow.runs` (labels `flow`, `outcome`: `completed` or `rejected`),
  `flow.preparation.errors` for a rejected run (labels `flow` and `code`,
  the stable code of each error), `flow.duration_ms` and, for each stage,
  `flow.stage.duration_ms` (labels `flow`, `stage`, `outcome`).
  `BootTelemetry` records a `BootReport`: `framework.boot.duration_ms` and
  the gauge `framework.boot.providers`, labelled with the environment.
  Labels hold names the application and its rules give, never the input,
  an error's field (an indexed path such as `items.3.sku` would make them
  unbounded) or its text (E-047).
- **Codes 9370–9379 of block FW** belong to the adapters: 9370
  `NotAnExitCode`, 9371 `JobRejected`.
- **composer.json.** The three packages are in `suggest`; in
  `require-dev` at `^6.0`, so the suites run the adapters against the
  highest and the lowest release CI installs; and in `conflict` at
  `<6.0 || >=7.0`, as ADR-021 set out: an application cannot install a
  major the adapters were not tested on, and a new major gets a framework
  release that widens the range once its suites pass.
- **A lane.** `framework-integration` counts the work the adapters add to
  100 jobs and 100 commands over a one-stage flow, each run exported by a
  `FlowTelemetry` (§13.4, E-078).

## Consequences

### Positive

- A flow becomes a console command, the handler of a queued job or an
  exported run in one expression, and the business logic stays in the flow
  (ARFA 1.3 P4).
- A job whose input the flow rejects spends no retries, and the
  dead-letter queue holds the reason.
- A decode closure is checked against its request, on every protocol.

### Negative

- An application on framework 6.2 cannot install console, queue or
  observability 7 until a framework release allows it, even if it uses no
  adapter.
- The suites install three more packages, and the larger autoloader moves
  every lane: 0.11% on arfa-core, measured against 6.1.0's tree with and
  without them.
- `FlowTelemetry` counts errors by code, not by field: a dashboard shows
  which rules turn input away, not which fields.

## Alternatives Considered

- **A package per adapter** (kariricode/framework-console and the like):
  three more repositories to release for classes of a few lines; revisited
  if the namespace outgrows the kernel, as ADR-021 says of the reserved
  repositories.
- **`JobRejectedException` implementing kariricode/queue's
  `UnprocessableJobException`**: a class of `src/Exception` would need
  kariricode/queue to load; rejected for the queue's own
  `PermanentFailureException`, with the framework's failure as its cause.
- **Leaving the rejection to `RetryMiddleware`**: a queue without it would
  retry the job up to `maxRetries`; rejected.
- **Exit code 1 or 2 for a rejected input**: 2 says the command line was
  misused and 1 says nothing; 65 names input data that was wrong.
- **Labels by field**: unbounded; rejected.

## References

- KaririCode Specification 4.8.1 §8.4, §13.4, §31; errata E-047, E-075,
  E-076, E-078.
- ADR-016; ADR-019; ADR-021; kariricode/console ADR-017; kariricode/queue
  ADR-003, ADR-008, ADR-018.
- sysexits(3): https://man.freebsd.org/cgi/man.cgi?query=sysexits
- Prometheus, "Metric and label naming":
  https://prometheus.io/docs/practices/naming/
- Hohpe and Woolf, "Dead Letter Channel":
  https://www.enterpriseintegrationpatterns.com/patterns/messaging/DeadLetterChannel.html
- symfony/twig-bridge on Packagist (requires, dev requires, conflicts):
  https://packagist.org/packages/symfony/twig-bridge
