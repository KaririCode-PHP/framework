# SPEC-001: kariricode/framework

- **Status:** Accepted — 4.1.0; §7.1–§7.5 accepted in 4.2.0, under the compatibility promise since 4.4.0 (ADR-015, ADR-016); §7.8 accepted in 5.0.0 (ADR-018); one class per failure in 6.0.0 (ADR-019); discovery, middleware slots and the ports gateway in 6.1.0 (ADR-021); the Integration adapters in 6.2.0 (ADR-022); the protocol edges in 6.3.0 (ADR-023); current release 6.3.0
- **Date:** 2026-12-06; ARFA core 2026-12-12; asynchronous pipeline 2026-12-13; ecosystem integration and adapters 2026-12-18
- **Standards:** KaririCode Specification 4.8.1; ARFA 1.3 level 1 (Core);
  OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

## 1. Purpose

The application kernel of the KaririCode ecosystem: the composition root
that boots the service providers each component ships, on a container
the application chooses, and the HTTP entry point that runs the
middleware pipeline in front of the application's request handler. It
replaces the 4.0.1 tarball, never released, whose bridges, providers,
patterns and kernels are withdrawn (§11, §12). From 4.2.0 it also
implements the parts of the ARFA 1.3 Core that no component has: the
state, the pipeline over it, the DPO gateway and the adaptive rules
(§7.1–§7.5, ADR-015).

## 2. Components

| Type | Role |
|---|---|
| `Core\Application\Application` | `create()` checks the base path and the providers; `boot()` runs every `register()`, then every `boot()`; `path()` |
| `Core\Application\RegistrationContainer` (internal) | the container as providers see it while registering: `get()` refused |
| `Core\Application\BootReport` | the environment, the providers in order, the duration |
| `Core\Discovery\PackageManifest` | the providers installed packages and the application declare in composer.json, in dependency order; `cached()`, `providers()` (§3.4) |
| `Enum\Environment` | local, testing, staging, production; `fromResolver()`, `isDebug()` |
| `Core\Http\HttpKernel` | PSR-15 handler: the middleware pipeline, built once, in front of a request handler; `fromContainer()` |
| `Core\Http\MiddlewareHandler` (internal) | one layer of the pipeline |
| `Core\Http\MiddlewareSlot`, `MiddlewareStack` | the places of the pipeline in order, and the middleware ids by place (§5.1) |
| `Core\Http\FlowHandler` | PSR-15 handler of one route: decode closure, `Flow::run()`, encode closure (§7.6) |
| `Exception\*` | `FrameworkException` marker; the interfaces `ConfigurationException`, `ProviderException`, `FlowConfigurationException` and `FlowException`; one final exception per code (ADR-019); `FrameworkCode` |
| `Core\State\PayloadState`, `StateTransition`, `TransitionMeta`, `RetentionPolicy`, `RetentionMode`, `HistoryProtection`, `ProcessingError`, `SystemClock` (internal) | ARFA's immutable state, its history, how the history is kept and sealed, its errors and its clock (§7.1) |
| `Core\Pipeline\StatePipeline`, `Stage`, `ErrorStrategy`, `ErrorAction`, `PipelineRun`, `StageRun`, `StageOutcome` | Algorithm 1 and the measurements of a run (§7.2) |
| `Core\Pipeline\AsyncPipeline` | the same pipeline by Algorithm 2, on kariricode/contract's promise port (§7.8) |
| `Core\Preparation\Preparation`, `PreparationResult`, `PreparationError` | the DPO gateway, Algorithm 3 (§7.3) |
| `Core\Adaptive\AdaptiveControl`, `ThresholdRule`, `Comparison`, `AdaptationAction`, `AdaptationKind` | Algorithm 6, once per run (§7.4) |
| `Core\Flow\Flow`, `FlowResult`, `FlowEdge` | the canonical execution of ARFA 1.3 §3.3 (§7.5), behind any protocol (§7.7), synchronously or on promises (§7.8) |
| `Integration\Console\FlowCommand`, `ConsoleCall` | a flow as a kariricode/console command (§7.9) |
| `Integration\Queue\FlowJobHandler`, `QueueDelivery` | a flow as the handler of a kariricode/queue job (§7.9) |
| `Integration\Observability\FlowTelemetry`, `BootTelemetry` | runs and boots exported through kariricode/observability (§7.9) |
| `Integration\Grpc\FlowService` | the methods of a kariricode/grpc service as flows (§7.9) |
| `Integration\GraphQL\FlowResolver`, `GraphQLCall` | a kariricode/graphql field resolved by a flow (§7.9) |
| `Integration\WebSocket\FlowMessageHandler`, `WebSocketCall` | the messages of a kariricode/websocket endpoint served by a flow (§7.9) |

The package depends on kariricode/contract (`DI\ServiceProvider`,
`DI\BindableContainer`, `Environment\EnvironmentResolver`, the exception
families, the result contracts, since 5.0.0 the promise port
`Async\Promise` and `Async\PromiseFactory`, and since 6.1.0 the ports
`Sanitizer\Sanitizer`, `Validator\Validator` and `Transformer\Transformer`),
kariricode/exception, PSR-7 and PSR-15, and PSR-20 for the clock of the
ARFA core (ADR-015), which the boot also binds in the container (ADR-021). No
KaririCode component and no event loop is required (ADR-003, ADR-018): the
adapters of `Integration` import kariricode/console, queue, observability,
grpc, graphql and websocket, which an application installs to use them
(§7.9, ADR-022, ADR-023). Since 6.3.0 `FlowResult` and `PreparationError`
implement the contract's `Result\ValidationResult` and
`Result\ValidationError`, and the package now requires kariricode/exception
`^3.0`, whose `Failure` the console, gRPC and WebSocket adapters build
(ADR-023, ADR-027).

## 3. Application

### 3.1 Creation

`Application::create(basePath, environment, container, providers)`:

| Argument | Rule | Failure |
|---|---|---|
| `basePath` | absolute path (`/`, a drive with a separator, or a UNC prefix) to a readable directory, no NUL byte; kept as `realpath()` | 9300 |
| `environment` | an `Environment` | — |
| `container` | any `KaririCode\Contract\DI\BindableContainer` | — |
| `providers` | every entry a `ServiceProvider`, each class once; keys dropped, order kept | 9301, 9302 |

### 3.2 Boot

1. A container that has `Application::class` bound has booted (or failed
   to boot) an application: 9310.
2. Bind the application and its `Environment` under their classes, and a
   PSR-20 `ClockInterface` reading the system clock unless the container
   has one (ADR-021).
3. Register: for each provider in order, `register()` through a
   `RegistrationContainer`; `get()` throws 9311 there; any exception
   stops the boot as 9312 with the exception as the previous one.
4. Close the registration window.
5. Boot: for each provider in order, `boot()`; any exception stops the
   boot as 9313 with the exception as the previous one.
6. Bind and return the `BootReport`.

### 3.3 Paths

`path('')` is the base path; `path($relative)` joins a relative path
without a `..` segment, a leading separator, a drive or a NUL byte (9304).

### 3.4 Discovery

`PackageManifest::fromComposer(basePath)` and
`PackageManifest::cached(basePath, cacheFile)` (ADR-021):

| Rule | Failure |
|---|---|
| reads `composer.json` at the base path and `installed.json` under `config.vendor-dir` (default `vendor`), Composer 2's object or Composer 1's list | 9305 when missing, unreadable, not JSON or not Composer's layout |
| each package's `extra.kariricode.providers` is a list of class names, a leading backslash dropped | 9306 (`notAClassName`) |
| a package comes after the packages it requires (a require cycle keeps installed.json's order); the application's own providers come last, under its `name` or `__root__` | — |
| `extra.kariricode.dont-discover` of the application lists package names, or `*` for every package | 9305 when not a list of strings |
| `providers(...$configured)` builds each declared class by reflection, with no argument; a configured instance replaces its class; the remaining configured instances follow in order | 9306 for a class that does not exist, is no `ServiceProvider` or is not instantiable, or needs arguments; 9302 for two instances of one class |
| `cached()` reads a JSON file holding the layout, the size and modification time of both Composer files and the manifest; a missing, stale or damaged file is rebuilt and written through a temporary file and a rename | 9307 when it cannot be written |

## 4. Environment

`Environment::fromResolver($resolver, 'APP_ENV')`: unset means
`production`; the value, trimmed and lower-cased, must be `local`,
`testing`, `staging` or `production` (9303, naming the variable only).
`isDebug()` is true for `local` and `testing` (ADR-008).

## 5. HTTP Kernel

| Operation | Behaviour |
|---|---|
| `new HttpKernel($handler, $middleware)` | entries must be `MiddlewareInterface` (9321, by position); keys dropped; layers composed outermost first |
| `HttpKernel::fromContainer($container, $handler, $middleware)` | each id resolved once: a failure is 9322 (previous kept); a handler that is no `RequestHandlerInterface` is 9320; a middleware that is no `MiddlewareInterface` is 9321 |
| `HttpKernel::fromContainer($container, $handler, $stack)` | a `MiddlewareStack` gives its ids in slot order (§5.1) |
| `handle($request)` | runs the pipeline; exceptions reach the caller unchanged |

The kernel installs no error handler; kariricode/runtime serves it and
answers exceptions (ADR-006).

### 5.1 Middleware slots

`MiddlewareSlot`, outermost first: `Correlation`, `Tracing`, `Metrics`,
`Cors`, `ErrorBoundary`, `Transport`, `Throttle`, `Authentication`,
`Tenancy`, `Localization`, `Authorization`, `Application` (ADR-021).
`MiddlewareStack::with($slot, ...$ids)` returns a new stack; `ids()` lists
the ids slot by slot in that order, and inside a slot in the order added.
An id the stack holds already, in any slot, is 9323.

## 6. Error Codes: FW 9300–9399

| Code | Case | Exception (family) |
|---|---|---|
| 9300 | InvalidBasePath | InvalidBasePathException, ConfigurationException (Configuration) |
| 9301 | NotAProvider | NotAProviderException, ConfigurationException (Configuration) |
| 9302 | DuplicateProvider | DuplicateProviderException, ConfigurationException (Configuration) |
| 9303 | InvalidEnvironment | InvalidEnvironmentException, ConfigurationException (Configuration) |
| 9304 | InvalidPath | InvalidPathException, ConfigurationException (Configuration) |
| 9305 | ManifestUnreadable | ManifestUnreadableException, ConfigurationException (Configuration) |
| 9306 | UndiscoverableProvider | UndiscoverableProviderException, ConfigurationException (Configuration) |
| 9307 | ManifestUnwritable | ManifestUnwritableException, ConfigurationException (Configuration) |
| 9310 | AlreadyBooted | AlreadyBootedException, ConfigurationException (Configuration) |
| 9311 | ResolvedWhileRegistering | ResolvedWhileRegisteringException, ConfigurationException (Configuration) |
| 9312 | RegistrationFailed | RegistrationFailedException, ProviderException (ContainerFailure) |
| 9313 | BootFailed | BootFailedException, ProviderException (ContainerFailure) |
| 9320 | NotARequestHandler | NotARequestHandlerException, ConfigurationException (Configuration) |
| 9321 | NotAMiddleware | NotAMiddlewareException, ConfigurationException (Configuration) |
| 9322 | ServiceUnresolvable | ServiceUnresolvableException, ConfigurationException (Configuration) |
| 9323 | DuplicateMiddleware | DuplicateMiddlewareException, ConfigurationException (Configuration) |
| 9330 | InvalidMetadata | InvalidMetadataException, FlowConfigurationException (Configuration) |
| 9331 | InvalidRetention | InvalidRetentionException, FlowConfigurationException (Configuration) |
| 9332 | UnhashableData | UnhashableDataException, FlowException (Configuration) |
| 9340 | InvalidStageName | InvalidStageNameException, FlowConfigurationException (Configuration) |
| 9341 | DuplicateStage | DuplicateStageException, FlowConfigurationException (Configuration) |
| 9342 | ErrorHandlerMismatch | ErrorHandlerMismatchException, FlowConfigurationException (Configuration) |
| 9343 | StageFailed | StageFailedException, FlowException (Runtime), carries the state |
| 9344 | NotAState | NotAStateException, FlowException (Configuration) |
| 9345 | UnknownStage | UnknownStageException, FlowConfigurationException (Configuration) |
| 9350 | NotAPreparationError | NotAPreparationErrorException, FlowException (Configuration) |
| 9360 | InvalidRule | InvalidRuleException, FlowConfigurationException (Configuration) |
| 9361 | TooManyRules | TooManyRulesException, FlowConfigurationException (Configuration) |
| 9370 | NotAnExitCode | NotAnExitCodeException, ConfigurationException (Configuration) |
| 9371 | JobRejected | JobRejectedException (Validation), carries the job's identifier and the errors; the cause of the queue's PermanentFailureException |
| 9372 | NotAGrpcResponse | NotAGrpcResponseException, ConfigurationException (Configuration) |
| 9373 | InputRejected | InputRejectedException (Validation), carries the errors and implements both Contract and GraphQL ClientSafe |
| 9374 | JobNotSettled | JobNotSettledException, ConfigurationException (Configuration), carries the type the encoder answered; the cause of the queue's PermanentFailureException |
| 9375–9399 | not used | — |

Each code has its own final class, built only by its named constructors,
one per rule, that take no text from their callers (ADR-019); the interfaces
of the table take the failures of their codes. Messages start with
`[FW_NNNN]` and name variables, classes, stages and service ids, quoted;
never a rejected value, a path or another exception's message
(Specification 4.8.1 E-047, ADR-012).

## 7. ARFA 1.3

| Principle | In this package |
|---|---|
| P1 Immutable state | `Application`, `HttpKernel`, `MiddlewareHandler`, `BootReport` and every type of the ARFA core are `final readonly`; `PayloadState` holds invariants I1–I4 (§7.1); the only mutable state is the registration window's flag |
| P2 Reactive flow composition | `StatePipeline`: stages composed in order over PayloadState, synchronously (§7.2); `AsyncPipeline`: the same stages chained on promises (§7.8) |
| P3 Metric-driven adaptive control | `AdaptiveControl`: threshold rules evaluated once per run, at most 32 (§7.4) |
| P4 Protocol agnosticism | the application knows no protocol; HTTP lives in `Http\`; `Flow` starts after decoding and ends before encoding (§7.5) |
| P5 Continuous observability | `BootReport`: environment, providers, duration; `PipelineRun`: the per-execution metrics of ARFA 1.3 §9.2 |

Level 1, Core (ARFA 1.3 §6.2): synchronous execution on any PHP 8.4
runtime, with no event loop and no extension. The Core requirements are
met here (state, synchronous pipeline, DPO gateway) and in the protocol
packages (abstraction for request and response protocols: kariricode/router's
normalizers); the recommended ones too (adaptive rules per run, metrics
per execution, a configurable retention). Level 2, Reactive (§6.3),
adds futures, a non-blocking event loop and non-blocking I/O. Since 5.0.0
the pipeline also runs by Algorithm 2, on the promises of an event loop
the application brings (§7.8); the package still declares level 1,
because level 2 also asks for non-blocking drivers and a way to detect a
blocking call (ADR-017, steps 3 and 4). Persistent workers belong to
level 3, Full (§6.4), which also requires level 2; worker mode is
kariricode/runtime's.

### 7.1 State (4.2.0; @api since 4.4.0)

`PayloadState::create(data, retention = full, metadata = [], clock = system)`
is version 1: the data, metadata (non-empty string keys, scalar or null
values, else 9330), no errors, no history, `hash = sha256(serialize(data))`
(9332 when the data does not serialize) and `timestamp` in nanoseconds
since the Unix epoch, read from the PSR-20 clock at microsecond precision.
Every successor reads the same clock.

| Operation | Result |
|---|---|
| `transform(fn)` | version + 1; the data `fn` returns; a `StateTransition` (version, timestamp, input and output hash, snapshot) appended and kept as the retention policy says |
| `withError(error)` | same data, version, hash, history and timestamp; one more `ProcessingError` (Axiom 4.1.3) |
| `revertTo(version)` | null unless the history kept that version; else version + 1 with that snapshot, opened when the policy seals, and a transition whose `targetVersion` is the version restored (Algorithm 7) |
| `withoutHistory()` | the same state with an empty history (ARFA 1.3 §12.5) |
| `hasIntactHistory()` | every snapshot, opened when the policy seals, hashes to its transition; consecutive transitions chain; the newest ends at the state's hash (Theorem 4.4.5) |

`RetentionPolicy`: `full()` (the default), `bounded(last ≥ 1)` (else 9331),
`sampled(fn)`, whose predicate receives a `TransitionMeta` (version,
timestamp, `isRevert`) and never the data, and `disabled()`.
`sealedWith(HistoryProtection(seal, unseal))` returns the same policy
keeping every snapshot sealed: the application's `seal` encrypts the
sensitive fields before the history keeps them and `unseal` opens them
for `revertTo()` and `hasIntactHistory()` (ARFA 1.3 §12.5); the hashes
are those of the data before sealing. Invariants: I1 immutable
(`final readonly`), I2 a version only grows, I3 `count(history) ≤
version − 1`, I4 the hash of every version is computed from its data,
reversions included.

### 7.2 Pipeline (4.2.0; @api since 4.4.0)

`new StatePipeline(stages, strategy = FailFast, handler = null, skipped = [])`
refuses a stage listed twice (9341), a handler with FailFast or
Accumulate or none with Custom (9342), and a skipped name it does not
have (9345). A `Stage` is a name (`[a-z0-9][a-z0-9._-]{0,63}`, else 9340)
and a closure: `Stage::state()` receives the state, `Stage::data()` the
data, run through `transform()`.

`run(state)` runs Algorithm 1 and returns a `PipelineRun` (final state,
one `StageRun` per stage, duration in nanoseconds):

| A stage… | FailFast | Accumulate | Custom |
|---|---|---|---|
| returns a state | next stage | next stage | next stage |
| throws a refusal: an `Exception` whose family is the caller's fault | the refusal, as it was thrown (ADR-026) | error added, next stage | the handler's `ErrorAction`: Continue (error added), Skip (error dropped), Halt (the refusal) |
| throws any other `Exception` | 9343, carrying the state with the error | error added, next stage | the handler's `ErrorAction`: Continue (error added), Skip (error dropped), Halt (9343) |
| throws an `Error` | reaches the caller | reaches the caller | reaches the caller |
| returns anything else | 9344 | 9344 | 9344 |
| is skipped | `StageOutcome::Skipped`, 0 ns | the same | the same |

`PipelineRun::metrics()` lists, by name, `pipeline.duration` (ms),
`pipeline.state.version`, `pipeline.errors.count`, and
`processor.{stage}.duration` (ms), `.success` and `.failure` (1.0 or
0.0) for each stage that ran; `metric(name)` answers one of them, null
otherwise. `skipping(stage)` returns the same pipeline with the stage
skipped.

### 7.3 Preparation (4.2.0; @api since 4.4.0)

`new Preparation(sanitize, validate, transform, construct)`;
`prepare(input)` runs `sanitize`, then `validate` on the sanitized input;
when validation returns errors, the result is rejected and neither
`transform` nor `construct` runs; otherwise the result holds
`construct(transform(sanitized))`. Validation returns a list of
`PreparationError` (field, code, message); anything else is 9350.
Since 4.3.0 the phases also take the results of the components' engines
through kariricode/contract 2.13 (its ADR-010): a `SanitizationResult`
from `sanitize` and a `TransformationResult` from `transform` are
unwrapped (`$sanitized`, `$transformed`), and a `ValidationResult` from
`validate` becomes one `PreparationError` per error, in its order
(`$field`, `$code`, `$message`). A `ValidationResult` that is invalid and
lists no error is 9350, so it never passes for valid input.

### 7.4 Adaptive control (4.2.0; @api since 4.4.0)

`new ThresholdRule(metric, comparison, threshold, action)` refuses a
metric a run does not report or a threshold that is not finite (9360).
`new AdaptiveControl(rules)` takes at most `MAX_RULES` = 32 (9361) and
only rules (9360). `evaluate(run)` lists the run's metrics once and
returns the actions of the rules that hold on them, in order:
`Comparison::Above` and `Below` are strict, and a rule on a stage that
did not run does not hold. `adapt(pipeline,
actions)` applies `SkipStage` through `skipping()` (9345 for a stage the
pipeline does not have) and ignores `Alert`.

### 7.5 Flow (4.2.0; @api since 4.4.0)

`new Flow(preparation, pipeline, retention, control = null, clock = null)`
checks every `SkipStage` action of the rules against the pipeline (9345). `run(input,
metadata = [])`: a rejected input returns `FlowResult` with its errors,
no run and `next` the same flow, and no state is created; a prepared one
becomes `PayloadState::create(value, retention, metadata, clock)`, runs
through the pipeline, and, with adaptive control, returns the actions and
as `next` a flow whose pipeline those actions reconfigured (the same flow
when none matched). At level 1, `next` serves the next input of the same
request: no rule brings a skipped stage back, and adaptation across
requests is level 3 (ARFA 1.3 §6.4).

### 7.6 FlowHandler (4.2.0; @api since 4.4.0)

`new FlowHandler(flow, decode, encode, metadata = null, observe = null,
observeFailure = null)` is a PSR-15 `RequestHandlerInterface`.
`handle(request)` calls `decode(request)` for the flow's input and, when
given, `metadata(request)` for the state's metadata, runs
`flow->run(input, metadata)` and returns `encode(result, request)`. The
closures carry the protocol (steps 1, 11 and 13 of ARFA 1.3 §3.3), so
the kernel needs no PSR-17 factory. Every request runs the flow the
handler was built with; `FlowResult::$next` reaches the encoder and is
dropped with the request. An encoder that returns no `ResponseInterface`
is a `TypeError` at the return of `handle()`; the flow's own errors
(9330, 9332, 9343, 9344, 9350) and what a stage refused reach the caller
unchanged, so the kernel's error middleware maps them. `observe(result, request)`, when
given, runs once per request, after the flow and before the encoder: the
synchronous export of ARFA 1.3 §10 (ADR-016). `observeFailure` hears of
a run that throws, as on `FlowEdge` (§7.7).

### 7.7 FlowEdge (4.4.0)

`new FlowEdge(flow, decode, encode, metadata = null, observe = null,
observeFailure = null)` serves a flow on any protocol. `handle(request):
mixed` calls `decode(request)` and, when given, `metadata(request)`,
runs `flow->run(input, metadata)`, calls `observe(result, request)` when
given, and returns `encode(result, request)`, unchecked. A gRPC service
method, a GraphQL resolver or a console command calls it with its native
request; kariricode/router's normalizers route those requests, the
console's since kariricode/console 4.8 (ADR-016). The suites check a
round trip for a command line, a unary gRPC call and a GraphQL mutation
(ARFA 1.3 Appendix D).

Since 6.2.0 the edge is generic over the native request (`@template
TRequest`): decode, encode, metadata and observe take the request `handle()`
receives, so a closure typed on its request passes PHPStan and Psalm. The
type is checked statically only (ADR-022).

When `flow->run()` throws, `observeFailure(error, request)`, when given, runs
once and the caller receives the same exception, unchanged, even when
`observeFailure` throws; `observe` and `encode` do not run. A decoder, a
metadata closure or an encoder that throws is not reported there: no run
failed (ADR-024).

### 7.8 AsyncPipeline, Flow::runAsync() and FlowEdge::handleAsync() (5.0.0)

`new AsyncPipeline(pipeline, promises)` takes a `StatePipeline`, whose
stages, strategy and skipped stages it runs, and a kariricode/contract
`Async\PromiseFactory`, whose promises run their handlers on the
application's event loop. `run(state)` runs Algorithm 2 of ARFA 1.3
§4.3.2 and returns a `Promise<PipelineRun>` before any stage runs: the
chain starts from a promise resolved with the state, each stage runs
inside a handler, and a stage may return the next state or a promise of
it, which the chain adopts.

| A stage… | FailFast | Accumulate | Custom |
|---|---|---|---|
| settles with a state | next stage | next stage | next stage |
| throws an `Exception`, or its promise rejects with one | rejects with the refusal, or with 9343 carrying the state with the error | error added, next stage | the handler's `ErrorAction`, through `StatePipeline::recover()` |
| throws an `Error`, or its promise rejects with one | rejects with it, unchanged | the same | the same |
| settles with anything else | rejects with 9344 | the same | the same |
| is skipped | `StageOutcome::Skipped`, 0 ns | the same | the same |

A rejection the strategy does not recover passes the remaining stages
without running them (Promises/A+ 2.2.7.4). The run fulfills with the
`PipelineRun` of §7.2: a stage's duration runs from its call until its
promise settles and the pipeline's handler runs, the run's ends when its
last stage settles, and an empty pipeline fulfills with a run of 0 ns.
One pipeline may run many states at once, each on a chain of its own.

`Flow::runAsync(input, promises, metadata = [])` prepares the input and
creates the state at once, runs the pipeline on `AsyncPipeline`, and
evaluates adaptive control when the run settles: the promise fulfills
with the `FlowResult` `run()` returns, `$next` included, and a rejected
input fulfills with its errors without running a stage. It never throws:
9330, 9332, 9350 and what a preparation phase throws reject the promise.

`FlowEdge::handleAsync(request, promises)` calls `metadata(request)` and
`decode(request)` at once, runs `flow->runAsync()`, and once the result
settles calls `observe(result, request)`, then `encode(result,
request)`, whose promise, when it returns one, is adopted. It never
throws: what a closure throws rejects the promise, and an observer that
throws keeps the encoder from running, as in `handle()`. When the promise
of `runAsync()` rejects, `observeFailure(error, request)` runs, and the
promise rejects with the same exception.

Psalm 6.19 cannot infer what `then()` returns when a handler returns a
promise (L-13); PHPStan checks those calls.

### 7.9 The Integration adapters (6.2.0)

Each adapter is typed against the released package it serves a flow to
and loads only where that package is installed (ADR-022).

| Adapter | Package | Behaviour |
|---|---|---|
| `FlowCommand(name, description, edge, configure = null)` | kariricode/console 6 or 7 | a `Command`: `configure()` runs the closure on the definition; `execute()` hands the edge a `ConsoleCall(input, output)` and returns the `ExitCode` its encoder answers, or throws 9370 for anything else; for a refusal (§7.2) it writes `✗ message` on the error output, escaped, with the origin at `-v`, and returns the sysexits(3) code of the family under either policy (ADR-027) |
| `FlowCommand::report(result, call)` | kariricode/console 6 or 7 | the encoder of a command: `Success`; for a rejected run each error as `✗ field: message`, escaped by `AnsiFormatter::escape()`, in the console's `<e>` style, and `DataError` (65) |
| `FlowJobHandler(edge)` | kariricode/queue 6 | a `JobHandler`: `handle()` hands the edge a `QueueDelivery(job, envelope)`, and throws the queue's `PermanentFailureException` with 9374 as its cause when the encoder answers anything but `null` (ADR-025) |
| `FlowJobHandler::forFlow(flow, decode)` | kariricode/queue 6 | the handler of a flow, whose edge encodes with `settle()` |
| `FlowJobHandler::settle(result, delivery)` | kariricode/queue 6 | the encoder of a job: `null`; for a rejected run, throws the queue's `PermanentFailureException` with 9371 as its cause, so the job goes to the dead-letter queue at once |
| `FlowTelemetry(observability, flow)` | kariricode/observability 6 or 7 | an observer: `flow.runs` {flow, outcome}; for a rejected run `flow.preparation.errors` {flow, code}, once per error; for a completed one `flow.duration_ms` {flow} and `flow.stage.duration_ms` {flow, stage, outcome} |
| `FlowTelemetry::failed(error, request)` | kariricode/observability 6 or 7 | an `observeFailure`: `flow.runs` {flow, outcome = `failed`, error.type}, the class of the exception (ADR-024) |
| `BootTelemetry(observability)` | kariricode/observability 6 or 7 | invoked with a `BootReport`: `framework.boot.duration_ms` and the gauge `framework.boot.providers`, both {environment} |
| `FlowService(name, methods)` | kariricode/grpc 6 | a `ServiceHandler`: `handle(method, request)` hands the `GrpcRequest` to the method's edge and returns the `GrpcResponse` its encoder answers, or throws 9372; a method without an edge answers UNIMPLEMENTED |
| `FlowService::reply(message)` | kariricode/grpc 6 | the encoder of a method: OK with the message the closure encodes; for a rejected run `Status::of(Failure::invalid(result))`, INVALID_ARGUMENT with a FieldViolation per error |
| `FlowResolver(edge)` | kariricode/graphql 6 | a `Resolver`: `resolve()` hands a `GraphQLCall(source, arguments, context, info)` to the edge |
| `FlowResolver::data(data)` | kariricode/graphql 6 | the encoder of a field: the closure's value; for a rejected run throws 9373, whose message is fixed and whose extensions are `code`, `reason` and `errors` |
| `FlowMessageHandler(edge)` | kariricode/websocket 6 | a `MessageHandler`: `onMessage()` hands a `WebSocketCall(connection, message)` to the edge; the other events do nothing |
| `FlowMessageHandler::reply(message)` | kariricode/websocket 6 | the encoder of a message: sends the closure's message, if any; for a rejected run `Message::failure(Failure::invalid(result))` |

What a stage throws reaches the queue or the gRPC, GraphQL or WebSocket
server unchanged, and so does a failure the console's `Application`; their
policies give the exit code, decide on a retry or encode the failure. A rejected run is the
contract's `ValidationResult`: `$isValid` is false and its errors are the
contract's `ValidationError`s, so `Failure::invalid($result)` is its failure
on every protocol, HTTP problem details and SSE error events included. The
labels hold names the application and its rules give, never the input or
an error's field or text (E-047). composer.json lists the six packages in
`suggest`, in `require-dev` at `^6.0` and in `conflict` at
`<6.0 || >=7.0`.

## 8. Ecosystem

| Package | Relation |
|---|---|
| kariricode/contract ^2.16 | required: DI, environment, exception, result and promise contracts |
| kariricode/exception ^3.0 | required: exception bases, CODE-BLOCKS.md |
| psr/http-message, psr/http-server-handler, psr/http-server-middleware | required: the HTTP kernel |
| psr/clock | required: the clock of the ARFA core (ADR-015) |
| kariricode/dependency-injection | suggested: the container; `^5.4` in `require-dev` |
| kariricode/runtime | suggested: serves the kernel and installs the process-level net (^6.0) |
| kariricode/error-handling | suggested: the process-level net, bound by its own provider (^2.0) |
| kariricode/async | suggested: promises on an event loop for §7.8; its provider binds the port (^6.0) |
| kariricode/http | suggested: `RouterRequestHandler`, middleware |
| kariricode/dotenv, kariricode/configurator | suggested: `EnvironmentResolver` implementations |
| kariricode/console | suggested: `FlowCommand` (§7.9); `^7.1` in `require-dev`, `<6.0 \|\| >=8.0` in `conflict` |
| kariricode/queue | suggested: `FlowJobHandler` (§7.9); `^6.4` in `require-dev` (provisional pre-release test pin to Queue main `25d0690` until 6.4 is published), `<6.0 \|\| >=7.0` in `conflict` |
| kariricode/observability | suggested: the middleware of the Correlation, Tracing and Metrics slots, `FlowTelemetry` and `BootTelemetry` (§7.9); `^7.1` in `require-dev`, `<6.0 \|\| >=8.0` in `conflict` |
| kariricode/grpc | suggested: `FlowService` (§7.9); `^6.1` in `require-dev`, `<6.0 \|\| >=7.0` in `conflict` |
| kariricode/graphql | suggested: `FlowResolver` (§7.9); `^6.1` in `require-dev`, `<6.0 \|\| >=7.0` in `conflict` |
| kariricode/websocket | suggested: `FlowMessageHandler` (§7.9); `^6.1` in `require-dev`, `<6.0 \|\| >=7.0` in `conflict` |

## 9. Security

### 9.1 Fail closed

| Case | Behaviour |
|---|---|
| Unknown APP_ENV value | 9303 at boot, never a debug environment |
| Unset APP_ENV | production (no debug) |
| Provider that is not one, or listed twice | 9301, 9302 at creation |
| Service resolved while providers register | 9311, the boot stops |
| Provider that throws | 9312 or 9313, the boot stops, no later provider runs |
| Second boot, or a boot after a failed one, on a container | 9310 |
| Kernel service missing or of the wrong kind | 9320–9322 when the kernel is built |
| Path with `..`, absolute, or with a NUL byte | 9304 |
| Exception in the pipeline | reaches the caller unchanged, family intact |
| Input that fails validation | rejected before transform, construct and state; no state is created (7.3, 7.5) |
| A stage that fails, under the default strategy | 9343, the run stops with the error in the state |
| A stage that refuses, under the default strategy | the refusal reaches the caller as it was thrown, family intact |
| The same on promises | the promise rejects with either; later stages do not run |
| A failure before the asynchronous pipeline starts | the promise of `runAsync()` or `handleAsync()` rejects with it; neither method throws |
| A run that throws, and an `observeFailure` that throws too | the caller receives what the run threw |
| A stage that returns no state | 9344 under every strategy |
| Data that does not serialize | 9332, no state without its hash |
| A rule skipping a stage the pipeline lacks | 9345 when the flow is built |
| A sealed snapshot that does not open to its data | `hasIntactHistory()` is false |
| An encoder of a `FlowCommand` that answers no `ExitCode` | 9370 at the execution, with the type it answered |
| A stage of a `FlowCommand` that refuses | its message, escaped, and the exit code of its family, never 0 |
| A queued job whose input the flow rejects | the queue's `PermanentFailureException`, caused by 9371: dead-lettered at once, never retried |
| An encoder of a `FlowJobHandler` that answers anything but `null` | the queue's `PermanentFailureException`, caused by 9374: dead-lettered at once, so a rejection it returned is never a completed job |
| An encoder of a `FlowService` method that answers no `GrpcResponse` | 9372 at the call, with the type it answered |
| A gRPC method without an edge | UNIMPLEMENTED, never a call of another method |
| A GraphQL field whose arguments the flow rejects | 9373: the field is null, its error shows the fixed message and the violations, never the input |

The suites' `fail-closed` group holds these cases.

### 9.2 Information

Messages carry no rejected value, path or nested message (E-047). The
kernel installs no handler that prints errors; the runtime answers them
with a generic body. `FlowCommand` escapes each error and refusal it prints,
so a message cannot open or close a console style, and `FlowTelemetry`
labels no metric with the input or an error's field or text.

### 9.3 OWASP ASVS 5.0, level 2

| Control | Requirement |
|---|---|
| Debug off unless the environment is local or testing; unknown values refused | V13.4.2 |
| Errors handled without fail-open fallbacks; boot stops on any provider failure | V16.5.3 |
| No values in messages | V16.2.5 |
| No global or static mutable state | V15.4 |
| Input validated before it reaches a domain type or the state (the DPO gateway) | V2.2.1 |
| Sensitive fields of the history encrypted by the application's seal, retention bounded, integrity checked (ARFA 1.3 §12.5) | V14.2.4 |

## 10. Quality Gates

Specification 4.8.1 §29.1 through kcode 1.9.0 (ADR-011); the record is
`docs/quality/QD-V480-COMPLIANCE.md`, measured on the CI run of each
release; the lanes `arfa-core` and `framework-kernel` keep the speed of the
ARFA core and of the HTTP kernel within 1% of their baseline (§13.4,
ADR-020), `framework-boot` the boot from the cached package manifest
(ADR-021) and `framework-integration` the work of the adapters on each job
and command (ADR-022); and `docs/quality/QD-V433-COMPLIANCE.md` keeps the
one of 4.1.0.

## 11. Known Limitations

| # | Limitation | Until |
|---|---|---|
| L-1 | No deferred providers in the kernel; kariricode/dependency-injection defers them itself | — (by design, ADR-002) |
| L-2 | No console or queue kernel: the console's `Application` and the queue's workers run the flows, which `FlowCommand` and `FlowJobHandler` adapt (§7.9) | — (by design, ADR-010, ADR-022) |
| L-3 | No attribute discovery; providers come from the Composer metadata packages publish, or are listed in the entry script (ADR-021) | — (withdrawn, ADR-004) |
| L-4 | No container in the package; the guides boot kariricode/dependency-injection, now on Packagist | — (by design, ADR-003) |
| L-5 | `BootReport::$durationMs` is wall-clock time (`microtime(true)`) | — |
| L-6 | `observe` runs before the encoder, inside the call: synchronously in `handle()`, on the loop in `handleAsync()`; an export that should not delay the answer must return at once | — (by design; `handleAsync()` since 5.0.0, ADR-018) |
| L-7 | Adaptive conditions are Above and Below on one run; windowed conditions need metrics across requests | level 3 (ADR-017) |
| L-8 | Pipeline data is dynamically typed: stages narrow `mixed` themselves | — (by design, ADR-015) |
| L-9 | Every state hashes its data with SHA-256 (invariant I4): the cost grows with the data ([measured](../explanation/the-cost-of-the-arfa-core.md)) | ARFA 1.4, a declared hash |
| L-10 | Timestamps have microsecond precision; ARFA 1.3 §4.2.1 asks for nanoseconds | — (PHP's wall clock; accepted by Specification E-071) |
| L-11 | At level 1, `FlowResult::$next` serves the same request; no rule restores a skipped stage; `FlowHandler` drops it with the request | level 3, with a restoring action |
| L-12 | On an event loop, a stage on a blocking driver stalls every chain on the loop, and nothing reports it | ADR-017, step 3 |
| L-13 | Psalm 6.19 binds `TNext` of `then()` both to `T` and to `Promise<T>` when a handler returns a promise; `psalm.xml` suppresses `InvalidArgument` for the arguments of `Promise::then`, and PHPStan checks them | a Psalm release that infers `T` from `T\|Promise<T>` |
| L-14 | A discovered provider is built with no argument; one that needs its configuration is passed in by the application | — (by design, ADR-021) |
| L-15 | Under PHP-FPM each request boots: the manifest stats two Composer files and reads the application's composer.json and its cache (the `framework-boot` lane) | — (a long-running runtime boots once) |
| L-16 | composer.json keeps kariricode/queue, grpc, graphql and websocket 7, and console and observability 8, out (`conflict`), even for an application that uses no adapter | a framework release whose suites pass on the new major (ADR-022, ADR-023) |
| L-18 | `InputRejectedException` (9373) is kariricode/graphql's `ClientSafe`, so it loads only where kariricode/graphql is installed; SSE has no adapter, since kariricode/sse has no handler contract | — (ADR-023) |
| L-17 | `FlowTelemetry` counts the errors of a rejected run by code, not by field, and exports the outcome of a run that throws, not its durations, and only where `failed()` is wired as `observeFailure` | — (by design, ADR-022, ADR-024) |

## 12. Errata

### 12.1 4.1.0 against the 4.0.1 tarball (2026-12-06)

Each was reproduced on the tarball's own classes with the real packages
installed before it was written down (QD-V433 §2).

| # | Tarball | 4.1.0 |
|---|---|---|
| F-01 | `class_exists()` probes for classes the packages do not have: with kariricode/cache installed, a no-op cache (`set()` false); with kariricode/logging, a `NullLogger`; with kariricode/event-dispatcher, a dispatcher that drops events | no probing; components' own providers (ADR-003, ADR-007) |
| F-02 | `DependencyInjection\Container` probed instead of `Core\Container`: the tarball's stub container ran with DI installed | the application passes its container |
| F-03 | APP_ENV `prod` or empty became `local`, debug on | 9303; unset means production (ADR-008) |
| F-04 | A misspelt provider in `config/app.php` skipped without a word; configuration errors swallowed | provider instances; 9301, 9302 (ADR-013) |
| F-05 | `register()` could resolve services despite ADR-001 | 9311 (ADR-001) |
| F-06 | Every pipeline exception wrapped in 9023 with the original message: NotFound became a generic failure | exceptions unchanged (ADR-006) |
| F-07 | Middleware resolved from the container on every request | resolved once, at boot |
| F-08 | A failing middleware factory lost its cause (9020 without previous) | 9322 keeps the previous exception |
| F-09 | `ConsoleKernel` looked for `Console\Application`; with kariricode/console bound under `Core\Application` it threw | withdrawn (ADR-010) |
| F-10 | Codes 9000–9099 collide with console 4.6.0 (9001–9007) | FW 9300–9399 (ADR-012) |
| F-11 | Static process singleton for `app()`; `method_exists()` throughout | none (ADR-009) |
| F-12 | `AbstractDpo` with methods, against §5.1 | withdrawn (ADR-009) |

## 13. References

- KaririCode Spec V4.3.3 (§5.1, §8.3, §8.4, §12, §18, §29–§32, E-047);
  ARFA 1.3 (§3.3, §4, §5, §6.2, §9, Appendices C and D); ADR-015.
- kariricode/contract ADR-005; kariricode/runtime ADR-004.
- PHP-FIG PSR-7, PSR-15; OWASP ASVS 5.0; Mark Seemann, "Composition
  Root" (2011).
