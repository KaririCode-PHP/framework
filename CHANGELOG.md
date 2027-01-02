# Changelog

All notable changes to kariricode/framework are documented here. The
format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the package uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- `PackageManifest::cached()` notices every change of the installed packages. It compared the size and the time of the
  two Composer files, so a deployment that sets one time on every file and keeps the cache file could boot with the
  providers of the version before. It now keeps a hash of each file; the first request after the update builds the
  cache file again.
- The guide to kariricode/runtime imports the present names of `SystemEnvironmentResolver` and `TenantMiddleware`, and
  installs the released packages.
- `devkit.lock` and `benchmarks/` stay out of the archive that Composer installs.

### Changed

- kariricode/http 7.0 and kariricode/grpc 7.0 are accepted beside 6.x. `conflict` refused grpc 7, and grpc 6 asks for
  http 6, so an application with both could not have taken http 7. No call of the framework changes; the README says
  what http 7 asks of `TrustedProxyMiddleware` and `ClientCertificateMiddleware` ([From 6.6](README.md#from-66)).

### Documentation

- The table of the middleware slots and the ecosystem map name a place for `TrustedProxyMiddleware` (kariricode/http),
  `IdempotencyMiddleware` (kariricode/idempotency) and `DeprecationMiddleware` (kariricode/rest-api).
- The README examples of `Preparation::through()` and `Flow::runAsync()` are complete and run in CI.
- The quality record has a new end-to-end run with the present packages, served by kariricode/runtime.

### Tests

- `SuggestedPackagesTest` runs the flow with kariricode/sanitizer, validator, transformer and async, which are now
  development dependencies.

## [6.6.1] - 2026-12-29

From 6.6.0 there is nothing to change in an application. From 6.5 or earlier, read
[Upgrading from 6.5](README.md#from-65) first: 6.6.0 requires `kariricode/exception` 3
and changed exit codes of `FlowCommand`.

### Changed

- `composer.json` names, in `suggest` and in `conflict`, the first versions of the other
  packages for `kariricode/exception` 3: console and observability 7.1, graphql, grpc and
  websocket 6.1. Earlier versions could not be installed next to 6.6.0 either, because they
  need 2.x. `composer update "kariricode/*"` updates all of them together;
  `composer update kariricode/framework` alone, or another package that still needs 2.x,
  leaves 6.5.0 in place.
- For the development of this package only: it declares KaririCode Specification 4.11.0, its
  quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md), and CI runs the
  gates with KaririCode DevKit 1.15.0, whose signature, commit and SHA-256 it checks first.

### Fixed

- `PackageManifest::cached()` builds the cache again when its file has no
  `packages`, or something else under that name. It read such a file as an
  application without packages and booted it without their providers. Where the
  process cannot write the file, the boot now stops with 9307, as for every cache
  that has to be built.

### Documentation

- SECURITY.md says that package discovery reads the JSON files of Composer and
  writes a cache file, which only the application should be able to write.
- The README says how to update from 6.5: which packages go together, and which exit codes
  of `FlowCommand` changed in 6.6.0.
- `SECURITY.md` states within how many days a confirmed vulnerability is corrected, why
  each runtime dependency is needed, which requirement of ASVS 5.0 each named test
  serves, and that each release is a signed tag.
- The docblock of `ConfigurationException` says that a service resolved while
  registering reaches the caller of `Application::boot()` as
  `RegistrationFailedException`.
- The README opens with what the kernel is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- *Limits* says what the history keeps by default, what its hashes prove, and which
  components declare no provider; the slot table names the middleware of
  kariricode/i18n and kariricode/authorization.

## [6.6.0] - 2026-12-29

### Changed

- Require kariricode/exception ^3.0. GraphQL input refusals now expose the
  same public message through the shared ClientSafe contract while retaining
  FW_9373 and the field extensions. A valid flow passed to Failure::invalid
  raises ValidResultIsNoFailureException.
- Development tests use released Dependency Injection 5.4.1, gRPC 6.1 and
  Queue 6.4. Queue 6.3 and earlier are not supported with Exception 3.
  The production kernel still requires no transport implementation.

- Adopt signed DevKit 1.14.0 and its first-party cognitive complexity rule (E-099), preserving the remaining toolchain pins and quality thresholds.

- **What a stage refuses is an answer of the command** (ADR-027). An exception
  whose family is the caller's fault, such as a `NotFound`, came out of a
  `FlowCommand` as `[CN_9002] The command … ended on an exception it did not
  catch.` with exit code 1, where HTTP answers 404. `FlowCommand` now writes
  `✗ <message>` on the error output, with the origin at `-v`, and exits with
  the sysexits(3) code of the family under either `ExitCodePolicy`: 65
  Validation, 64 Protocol, 66 NotFound, 77 Unauthenticated and
  PermissionDenied, 75 Conflict and ResourceExhausted. A failure still reaches
  the console's `Application`.

  **If a script tests for exit code 1** after a refusal, test for the code of
  the family, or for any code other than 0.

### Fixed

- `FlowCommand::report()` wrote `<error>…</error>`, a tag kariricode/console
  does not have, so the user read the tag around each error, on a terminal and
  in a pipe. It writes the console's `<e>` style.

## [6.5.0] - 2026-12-23

### Changed

- **What a stage refuses reaches the caller as it was thrown** (ADR-026). An
  `Exception` whose family is the caller's fault (Validation, Protocol,
  NotFound, Unauthenticated, PermissionDenied, Conflict, ResourceExhausted)
  halted the run inside `StageFailedException` (9343, Runtime): HTTP answered
  500 for an item that does not exist, and the queue tried the job again until
  its attempts ended. The README and ADR-022 already said that it arrived unchanged. Any
  other `Exception` still arrives inside 9343, with the state.

  **If you catch `StageFailedException` to read a refusal in its cause**, catch
  the refusal itself; the state does not travel with it.

## [6.4.0] - 2026-12-22

### Changed

- kariricode/console 7.0 installs next to the framework: `conflict` allows
  `^6.0 || ^7.0`. `FlowCommand` uses the `Command`, `Input` and `Output`
  contracts, which 7.0 does not change; the suites pass on both.
- kariricode/observability 7.0 installs next to the framework: `conflict`
  allows `^6.0 || ^7.0`. `FlowTelemetry` and `BootTelemetry` use the
  `Observability` contract, which 7.0 does not change; the suites pass on both.
  Without this, an application that uses both could not take 7.0, nor with it
  the provider defaults that kariricode/configurator 7.0 reads.

### Added

- `observeFailure`, the last, optional argument of `FlowEdge` and
  `FlowHandler`: a closure that receives the exception and the request of a
  run that threw (ADR-024).
- `FlowTelemetry::failed()`, the closure to pass there: it counts the run in
  `flow.runs` with `outcome` = `failed` and `error.type`, the class of the
  exception.
- `FlowJobHandler::forFlow(flow, decode)`: the handler of a flow, whose edge
  already encodes with `settle()` (ADR-025).
- `JobNotSettledException` (9374, Configuration).

### Fixed

- `FlowJobHandler` recorded a job the flow had rejected as completed when
  the encoder returned the rejection instead of throwing it. An answer other
  than `null` now fails the job, with 9374 as the cause of the queue's
  `PermanentFailureException`: it goes to the dead-letter queue at once and
  the flow does not run again (ADR-025). **Check your own encoders**: one
  that returns a value for a completed run, which was ignored, now fails the
  job after its flow ran; return `null`, or use `FlowJobHandler::settle()`.
- A flow that throws, such as a stage that fails under FailFast (9343), left
  no metric, because `observe` runs only after a run that returned.
  `FlowEdge::handle()`, `FlowEdge::handleAsync()` and `FlowHandler::handle()`
  now call `observeFailure` and rethrow the exception unchanged. **To export
  failed runs, wire both closures** of one `FlowTelemetry`:
  `observe: $telemetry(...)` and `observeFailure: $telemetry->failed(...)`.
  An edge without `observeFailure` works as before; with it, a dashboard
  that sums every `outcome` of `flow.runs` counts the failed runs too.

## [6.3.2] - 2026-12-21

### Fixed

- `PayloadState::hasIntactHistory()` now checks the live payload against its recorded hash even when no transitions are retained. This detects external drift; it does not prevent mutation or guarantee deep immutability. A successful history check now also serializes the live payload; serialization failures are reported as `FlowException` 9332.

## [6.3.1] - 2026-12-20

### Changed

- Clarified the security policy's scope, private reporting instructions, and
  responsibilities for downstream integrations. No runtime code changed.

## [6.3.0] - 2026-12-18

The protocol edges that ADR-021 announced (ADR-023): a flow serves the
methods of a kariricode/grpc service, a kariricode/graphql field or a
kariricode/websocket endpoint, and a rejected run is the ecosystem's
`Failure` on every protocol. Nothing breaks at run time.

### Added

- `FlowResult` implements kariricode/contract's `ValidationResult`, with
  `$isValid` false for a rejected input, and `PreparationError` its
  `ValidationError`: kariricode/exception's `Failure::invalid($result)` is
  the failure of a rejected run, which kariricode/http, grpc, websocket and
  sse encode with every field error.
- `Integration\Grpc\FlowService`: a kariricode/grpc 6 `ServiceHandler` with
  an edge per method; a method without one answers UNIMPLEMENTED.
  `FlowService::reply()` answers OK with the message the application
  encodes, or INVALID_ARGUMENT with a FieldViolation detail per error. An
  encoder that answers no `GrpcResponse` is `NotAGrpcResponseException`
  (9372, Configuration).
- `Integration\GraphQL\FlowResolver` and `GraphQLCall`: a kariricode/graphql
  6 `Resolver`. `FlowResolver::data()` returns the value the application
  shapes, or throws `InputRejectedException` (9373, Validation), which is
  kariricode/graphql's `ClientSafe`: the field is null and its error shows
  a fixed message and, as extensions, the category, the reason `FW_9373`
  and every error.
- `Integration\WebSocket\FlowMessageHandler` and `WebSocketCall`: a
  kariricode/websocket 6 `MessageHandler` that runs the edge for each
  message. `FlowMessageHandler::reply()` sends the application's answer, or
  the failure message with every error.
- composer.json: kariricode/grpc, graphql and websocket in `suggest`, in
  `require-dev` (`^6.0`) and in `conflict` (`<6.0 || >=7.0`).
- The lane `framework-integration` also counts 100 gRPC calls and 100
  WebSocket messages per pass.
- ADR-023; the guide "Serve a flow on any protocol" serves a gRPC method
  and a GraphQL field through the adapters, and answers a rejection on HTTP
  and SSE.

### Changed

- The package requires kariricode/exception `^2.1`, the release with
  `Failure`.
- The instruction baseline is measured again for every lane: the three
  packages the suites now install move the lanes the code did not change,
  as in 6.2.0.

## [6.2.0] - 2026-12-18

The first adapters of the `Integration` namespace that ADR-021 announced
(ADR-022): a flow becomes a kariricode/console command, the handler of a
kariricode/queue job, or runs and boots exported through
kariricode/observability. Nothing breaks at run time.

### Added

- `Integration\Console\FlowCommand` and `ConsoleCall`: a kariricode/console
  6 `Command` whose edge receives the input and the output of each
  execution; an optional closure declares its arguments and options.
  `FlowCommand::report()` exits with `ExitCode::Success`, or prints each
  error of a rejected input on a line of its own, escaped with
  `AnsiFormatter::escape()`, and exits with `ExitCode::DataError` (65).
- `NotAnExitCodeException` (9370, Configuration): the encoder of a
  `FlowCommand` answered something other than an `ExitCode`; `$type` names
  what it answered.
- `Integration\Queue\FlowJobHandler` and `QueueDelivery`: a kariricode/queue
  6 `JobHandler` whose edge receives the job and its envelope.
  `FlowJobHandler::settle()` throws, for a rejected input, the queue's
  `PermanentFailureException` caused by `JobRejectedException` (9371,
  Validation, with `$jobId` and `$errors`), so the job goes to the
  dead-letter queue at once instead of spending its retries.
- `Integration\Observability\FlowTelemetry`: an observer for `FlowEdge` and
  `FlowHandler` recording `flow.runs`, `flow.preparation.errors` by code,
  `flow.duration_ms` and `flow.stage.duration_ms` through the
  `Observability` facade; `BootTelemetry` records
  `framework.boot.duration_ms` and `framework.boot.providers` of a
  `BootReport`. No label holds the input or an error's field or text.
- composer.json: kariricode/console, queue and observability in `suggest`,
  in `require-dev` (`^6.0`) and in `conflict` (`<6.0 || >=7.0`).
- An instruction lane, `framework-integration` (§13.4, E-078): 100 jobs and
  100 commands per pass through the adapters, each run exported by a
  `FlowTelemetry`.
- ADR-022; the guide "Serve a flow on any protocol" runs a command and a
  queued job through the adapters and exports runs with `FlowTelemetry`.

### Changed

- `FlowEdge` is generic over the native request (`@template TRequest`):
  decode, encode, metadata and observe are checked against the request
  `handle()` receives, so a decoder typed on its request, as the class's
  own example writes one, passes PHPStan and Psalm. No change at run time.
- The instruction baseline is measured again in one environment for all
  eight lanes. The three packages the suites now install move the other
  lanes by up to 0.11% (arfa-core, against 6.1.0's tree with and without
  them); `framework-boot` measures 23,396,921 instructions under the JIT on
  6.1.0's own tree, not the 21,969,194 its record gave, and this release
  is within 0.02% of that.
- The documentation of the ecosystem map, SPEC-001 (§7.9, the codes
  9370–9371, L-16, L-17) and `FrameworkException`'s families.

## [6.1.0] - 2026-12-18

The kernel meets the ecosystem without naming it (ADR-021): it boots the
providers installed packages declare in their composer.json, orders the
middleware of several packages by slot, takes the processor family's
ports for the DPO gateway, and shares one clock with every provider.
Nothing breaks.

### Added

- `Core\Discovery\PackageManifest`: reads `extra.kariricode.providers` of
  the installed packages from Composer's installed.json (Composer 1 and 2)
  and of the application's composer.json, following `config.vendor-dir`;
  a package after the packages it requires, the application last;
  `extra.kariricode.dont-discover` keeps packages out (`*` for all).
  `providers(...$configured)` builds each declared class with no argument,
  and a configured instance takes the place of its class. `cached()` keeps
  the manifest in a JSON file keyed by the size and modification time of
  both Composer files.
- `ManifestUnreadableException` (9305), `UndiscoverableProviderException`
  (9306) and `ManifestUnwritableException` (9307): discovery fails closed;
  paths are typed data (`$composerFile`, `$cacheFile`), never in a message.
- `Core\Http\MiddlewareSlot` and `MiddlewareStack`: twelve slots, from the
  request id to the application's own middleware, in a documented order;
  `HttpKernel::fromContainer()` takes a stack; a middleware listed twice is
  `DuplicateMiddlewareException` (9323).
- `Preparation::through()`: the DPO gateway from kariricode/contract's
  `Sanitizer`, `Validator` and optional `Transformer`, which
  kariricode/sanitizer, validator and transformer implement.
- An instruction lane, `framework-boot` (§13.4, E-078): a pass boots 100
  applications from the cached manifest, with eight providers, on a
  kariricode/dependency-injection Container, in the `opcache` and `jit`
  modes.
- ADR-021; the explanation "The ecosystem map"; the guides declare a
  provider for discovery and order middleware by slot.

### Changed

- `boot()` binds a PSR-20 `ClockInterface` reading the system clock unless
  the container holds one, so every provider that reads the container's
  clock shares the kernel's.
- The interfaces' examples call `Application::create(...)->boot()`, the
  API the package has.
- ADR-004 and ADR-007 are amended by ADR-021.

## [6.0.0] - 2026-12-18

Conformance with KaririCode Specification 4.8.1: each failure has its own
final class (ADR-019), and a second instruction lane keeps the speed of the
HTTP kernel (ADR-020). The boot, the kernel and the ARFA core behave as
before. The README's "Upgrading from 5.x" maps every 5.x named constructor.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-019):
  twenty-four classes, such as `InvalidBasePathException` (9300),
  `RegistrationFailedException` (9312), `ServiceUnresolvableException` (9322),
  `StageFailedException` (9343) and `TooManyRulesException` (9361), built by
  named constructors that take no text from their callers.
  `ConfigurationException`, `ProviderException`, `FlowConfigurationException`
  and `FlowException` become the interfaces of their codes, so a `catch` of
  them keeps working.
- **Breaking:** `ConfigurationException::serviceUnresolvable($role, ...)`
  becomes `ServiceUnresolvableException::requestHandler()` and `middleware()`;
  `errorHandlerMismatch()` becomes `customWithoutHandler()` and
  `handlerWithoutCustom()`; `notAPreparationError($found)` becomes
  `returned()`, `listHolding()` and `invalidWithoutErrors()`; `invalidRule()`
  becomes `unknownMetric()`, `notFinite()` and `notAThresholdRule()`.
- **Breaking:** `FlowException::$state` is `StageFailedException::$state`;
  what a failure names is typed data (`$provider`, `$id`, `$type`, `$stage`,
  `$limit`), outside the message (E-047).
- **Breaking:** state data that does not serialize (9332), a stage that
  returned no state (9344) and a validation phase that answered out of
  contract (9350) are Configuration failures, no longer Runtime ones (E-076):
  only the code of the application can fix them.
- The inline overrides of `src/` name the tool limitation they work around
  (E-077).
- The `arfa-core` lane runs in the `jit` mode too; its baseline was measured
  again (54,369,574 instructions per pass in the `opcache` mode, 0.53% fewer
  than 5.0.0's).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The tests and the guides run against kariricode/http ^6.0.1; the `suggest`
  entries name kariricode/runtime, kariricode/async, kariricode/http and
  kariricode/configurator 6.0.
- The lock moves to kariricode/contract 2.17.1,
  kariricode/dependency-injection 5.1.0, kariricode/exception 2.2.1,
  kariricode/http 6.0.1 and kariricode/router 6.0.1.

### Added

- An instruction lane for the HTTP kernel (§13.4, E-078; ADR-020):
  `framework-kernel` sends 100 prebuilt requests through an `HttpKernel` with
  five middleware and a JSON response, in the `opcache` and `jit` modes,
  against `tools/quality/devkit-instructions.json` with a tolerance of 1%,
  through `composer perf-cachegrind`.
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php` keep the
  exceptions to §8.4 and the test names to §19.8 on every run;
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

## [5.0.0] - 2026-12-17

The pipeline runs on promises, by ARFA's Algorithm 2, on kariricode/contract's
promise port (ADR-018): step 2 of ADR-017. The package keeps declaring ARFA
1.3 level 1.

The folders of `src/` follow the project structure of the KaririCode
Specification (§31): the moved classes keep their names and their code,
and only their namespaces change.
- The lock moves to kariricode/contract 2.16.1,
  kariricode/dependency-injection 5.0.0, kariricode/exception 2.1.12,
  kariricode/http 5.0.0 and kariricode/router 5.0.0.

### Added

- `Core\Pipeline\AsyncPipeline`: runs a `StatePipeline`'s stages, strategy and
  skipped stages by Algorithm 2 on a kariricode/contract `PromiseFactory`.
  `run()` returns a promise of the `PipelineRun` before the first stage
  runs; a stage may return the next state or a promise of it; FailFast,
  Accumulate and Custom act on the chain; an `Error` rejects the promise
  unchanged; the measurements are those of `run()`.
- `Flow::runAsync()` and `FlowEdge::handleAsync()`: the flow and its edge on
  promises, with adaptive control and `observe` once the run settles; they
  never throw, and whatever `run()` and `handle()` would throw rejects the
  promise.
- ADR-018; SPEC-001 §7.8, L-12 and L-13; the README's *On an event loop*;
  the guide's *Serve it on an event loop*; `AsyncPipelineTest` and
  `AsyncFlowTest`, on a promise double over a task queue.
- ADR-017 (accepted in part): the plan for ARFA's Reactive and Full levels,
  with what the ecosystem has and what each level still needs; steps 1 and
  2 are done.
- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Framework\Adaptive\` | `KaririCode\Framework\Core\Adaptive\` |
  | `KaririCode\Framework\Application\` | `KaririCode\Framework\Core\Application\` |
  | `KaririCode\Framework\Flow\` | `KaririCode\Framework\Core\Flow\` |
  | `KaririCode\Framework\Http\` | `KaririCode\Framework\Core\Http\` |
  | `KaririCode\Framework\Pipeline\` | `KaririCode\Framework\Core\Pipeline\` |
  | `KaririCode\Framework\Preparation\` | `KaririCode\Framework\Core\Preparation\` |
  | `KaririCode\Framework\State\` | `KaririCode\Framework\Core\State\` |

- The tests mirror the new folders.
- The tests run against kariricode/dependency-injection ^5.0, which
  moved its folders the same way.
- The tests run against kariricode/http ^5.0, which moved its folders
  the same way.
- `StatePipeline::recover()` is public, so both algorithms decide alike.
- Requires kariricode/contract `^2.16`; suggests kariricode/async `^5.0`.
- `psalm.xml` suppresses `InvalidArgument` for the arguments of
  kariricode/contract's `Promise::then` only: Psalm 6.19 cannot infer what
  `then()` returns when a handler returns a promise, and PHPStan checks
  those calls (L-13).
- L-6: `observe` runs once the result settles in `handleAsync()`.
- L-10 and the README's limits cite the Specification's E-071, which
  accepts the microsecond precision of PHP's wall clock for ARFA's
  timestamps.
- The promise of §32.3 covers 37 public types.

## [4.4.0] - 2026-12-13

Flows on every protocol, and the ARFA core under the compatibility promise
(ADR-016).

### Added

- `Flow\FlowEdge`: serves a flow behind any native request, a command
  line, a gRPC call, a GraphQL operation; `handle()` decodes, runs the
  flow, lets `observe` export the run and encodes the answer.
- `FlowHandler` takes an `observe` closure, called once per request after
  the flow and before the encoder (ARFA 1.3 §10, synchronous export).
- Round-trip tests of one flow on a command line, a unary gRPC call and a
  GraphQL mutation (ARFA 1.3 Appendix D).
- ADR-016; the guide *Serve a flow on any protocol*; SPEC-001 §7.7.

### Changed

- The 27 types of the ARFA core move from `@experimental` to `@api`, after a
  review of their public API that changed nothing; with `FlowEdge`, the
  promise covers 36 public types.
- ADR-004 (attribute discovery) is withdrawn: providers stay listed in the
  entry script.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #18; no
  mutant escapes in the new code.

## [4.3.2] - 2026-12-13

Documentation and `composer.json` metadata only; no type changes.

### Fixed

- The description in `composer.json` and the README presented an HTTP
  kernel. They now lead with what the package is: the kernel of the
  KaririCode Framework and the reference implementation of the ARFA 1.3
  Core, whose business logic does not depend on the protocol (HTTP through
  its PSR-15 kernel; gRPC, GraphQL, WebSocket, SSE and the console through
  the components). The README's features start with the ARFA core and
  protocol independence; `composer.json` adds the keywords
  `protocol-agnostic`, `pipeline` and `dpo`.
- The README left out the PSR-20 clock among the dependencies and
  error-handling among the components' providers; the SPEC-001 header named
  4.1.0, the ARFA core as proposed and Spec V4.3.3.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #16.

## [4.3.1] - 2026-12-13

The process-level net of kariricode/error-handling, which kariricode/runtime
4.1 installs, in the guides and the suggestions. Documentation and
`composer.json` metadata only; no type changes.

### Changed

- `composer.json` suggests kariricode/error-handling ^1.2, whose provider
  binds the net that kariricode/runtime installs, and kariricode/runtime
  ^4.1. The kernel still requires no component and installs no handler
  (ADR-003, ADR-006, ADR-013).
- *Serve the application with kariricode/runtime* lists the net's provider
  in the bootstrap file and explains what it changes in a new section,
  *Report every failure once*. The README's HTTP kernel section and *What
  the kernel leaves to the components* say where the global handlers of
  the 4.0.1 line went. SECURITY.md's hardening checklist lists the net.
- QD-V460-COMPLIANCE measured again, on the CI run of pull request #14; the
  record it replaces was measured before 4.2.0.

### Fixed

- The README's requirements and SPEC-001 §8 named kariricode/contract
  ^2.12 and left out psr/clock, and SECURITY.md's supply chain left out
  psr/clock too; the package requires contract ^2.13 since 4.3.0 and
  psr/clock ^1.0 since 4.2.0.

## [4.3.0] - 2026-12-12

`Preparation` takes the results of the components' engines as they come,
through the result contracts of kariricode/contract 2.13.0 (its ADR-010).
Nothing is removed; the types of the ARFA core stay `@experimental`.

### Added

- A sanitize phase may return a `KaririCode\Contract\Result\SanitizationResult`
  and a transform phase a `TransformationResult`: `Preparation` unwraps
  `$sanitized` and `$transformed`. A validation phase may return a
  `ValidationResult`, whose errors become `PreparationError`s in their
  order. With kariricode/validator 3.2, sanitizer 2.2 and transformer 3.2
  the phases are one call to each engine.

### Changed

- Requires kariricode/contract ^2.13.
- 9350 also refuses a `ValidationResult` that is invalid and lists no
  error, so a broken result never passes for valid input; its message
  names both accepted shapes.

### Fixed

- The 4.2.0 entry below counted twenty-three final readonly types in the
  conformance suite; with `FlowHandler` it lists twenty-four.

## [4.2.0] - 2026-12-12

### Added

- The ARFA 1.3 Core, which no package of the ecosystem implemented
  ([ADR-015](docs/adr/ADR-015-arfa-core.md)), all `@experimental`:
  - `State\PayloadState`: versions, metadata, errors, a history under a
    `RetentionPolicy` (full, bounded, sampled on a `TransitionMeta`,
    disabled) and the SHA-256 of the data; `transform()`, `withError()`,
    `revertTo()`, `withoutHistory()` and `hasIntactHistory()` (invariants
    I1–I4, Algorithm 7, Theorem 4.4.5). Timestamps are nanoseconds since
    the Unix epoch from a PSR-20 clock, the system clock by default.
  - `RetentionPolicy::sealedWith(HistoryProtection)`: snapshots kept
    sealed by the application's own encryption and opened to revert and
    to verify (ARFA 1.3 §12.5).
  - `Pipeline\StatePipeline`: Algorithm 1 over named `Stage` closures,
    with `ErrorStrategy` FailFast (default), Accumulate and Custom
    (`ErrorAction` Continue, Halt, Skip), and a `PipelineRun` that lists
    the per-execution metrics of ARFA 1.3 §9.2 (`metrics()`, `metric()`).
  - `Preparation\Preparation`: the DPO gateway of Algorithm 3, which
    transforms and constructs only input that passed validation, with
    `PreparationResult` and `PreparationError`.
  - `Adaptive\AdaptiveControl`: Algorithm 6 once per run, at most 32
    `ThresholdRule`s evaluated on the run's metrics listed once,
    applying `SkipStage` and returning `Alert`.
  - `Flow\Flow` and `FlowResult`: the canonical execution of ARFA 1.3
    §3.3, whose `$next` carries adaptation to the next input.
  - `Http\FlowHandler`: a flow as the PSR-15 handler of a route, between
    a decode closure and an encode closure; every request runs the flow
    the handler was built with.
  - `Exception\FlowConfigurationException` (Configuration family) for
    setup errors and `Exception\FlowException` (Runtime family) for
    failures while a flow runs, with codes 9330–9361 in block FW: the
    state 9330–9339, the pipeline 9340–9349, the preparation 9350–9359,
    the adaptive control 9360–9369.
  - The guide [Run input through the ARFA flow](docs/how-to/run-input-through-the-arfa-flow.md),
    the README's *ARFA core* section and SPEC-001 §7.1–§7.6, with
    examples that run, and the explanation
    [The cost of the ARFA core](docs/explanation/the-cost-of-the-arfa-core.md),
    measured with `composer bench` and gated by `kcode perf:cachegrind`
    against `tools/quality/devkit-instructions.json` (Spec 4.6 §13.4).

- Guides in the kinds of KaririCode Specification 4.5.0 §17.2, indexed in
  [docs/README.md](docs/README.md#guides): a tutorial
  ([build your first application](docs/tutorials/first-application.md)),
  five how-to guides (service providers, the environment, the HTTP
  pipeline, tests, production with kariricode/runtime) and three
  explanations (the two-phase boot, failing at boot, what the kernel leaves
  to the components). Every PHP example in them and in the README asserts
  what the text says and passes `kcode docs:examples:run` (Devkit
  1.6.0); those that need packages this one does not install are
  marked `// illustrative` with the reason (ADR-014).

### Changed

- The conformance suite lists the ARFA core: twenty-four final readonly
  types, six pure enums, the third and fourth exception classes,
  twenty-four codes in seven documented ranges, fifteen ADRs and PSR-20
  where the core reads time.
- `require` adds psr/clock ^1.0, the PSR-20 interface the ARFA core
  reads time from; ADR-003 records the amendment (ADR-015).
- CI runs the PHP examples of the README, the guides and the docblocks
  with `kcode docs:examples:run`, in a job of its own that pins Devkit
  1.6.0, the first release with the command, by version and SHA-256; the
  gates keep Devkit 1.3.1 (ADR-014).
- `require-dev` adds kariricode/dependency-injection ^4.0, the container
  the guides' examples boot; `require` is unchanged (ADR-014).
- The README's *Usage* is the smallest application that runs; the
  production composition root it showed moved to
  [Serve the application with kariricode/runtime](docs/how-to/serve-with-kariricode-runtime.md).
  The boot report and path examples are complete programs.

### Fixed

- The README's *Conformance* table still listed Specification V4.3.3 and
  QD-V433 after the paragraph above it moved to 4.6.0; it lists 4.6.0.
- README, CONTRIBUTING and SECURITY named kcode 1.3.1 and 1.6.0; CI pins
  1.8.0 for every job.
- SPEC-001 L-4 said kariricode/dependency-injection was not on Packagist;
  it is.
- The ARFA 1.3 level names in SPEC-001 and the QD-V433 record: level 1 is
  Core, not Structural, and persistent workers belong to level 3 (Full),
  not level 2 (ARFA 1.3 §6). No code or declared level changes.

## [4.1.0] - 2026-12-06

The first tagged release. Nothing was tagged or published on Packagist
before; the repository held a placeholder README, and the earlier code
exists in one component tarball, 4.0.1 (2026-03-08), whose README and
SPEC advertise APIs this release withdraws, so the number moves above it
instead of naming two different packages. This release is the kernel
alone: the two-phase boot of the providers on kariricode/contract, the
environment and the HTTP kernel, verified end to end with
kariricode/dependency-injection, the tenancy, runtime and circuit-breaker
providers and kariricode/runtime serving HTTP. Every fix below was
reproduced first on the tarball's own classes with the real packages
installed.

### Spec V4.3.3 conformance (2026-12-06)

**Breaking** (against the 4.0.1 tarball)

- Requires `kariricode/contract` ^2.12 and `kariricode/exception` ^2.0.3
  besides PHP 8.4 and the PSR-7 and PSR-15 interfaces; psr/container,
  psr/log, psr/event-dispatcher and psr/simple-cache are no longer
  required. dependency-injection, runtime, http, dotenv and configurator
  are suggested; the nineteen other suggestions are gone.
- `ServiceProvider` and `BindableContainer` are kariricode/contract's
  (`KaririCode\Contract\DI`); `KaririCode\Framework\Contract\*`
  (Application, Kernel, ServiceProvider, DeferrableProvider, Bootstrapper,
  BindableContainer) is withdrawn (ADR-005).
- `Application::create(basePath:, environment:, container:, providers:)`
  replaces `createHttp()`, `createConsole()`, `createQueue()`,
  `register()`, `bind()`, `singleton()`, `make()`, `terminate()` and the
  `@internal` setters; `boot()` replaces `bootstrap()` and returns
  `BootReport` instead of `BootstrapResult`. The application is
  `final readonly`; services come from `$application->container`.
- The bootstrapper chain (LoadEnvironment, LoadConfiguration,
  RegisterProviders, BootProviders, SetupExceptionHandling) is withdrawn:
  the entry script passes the environment, the container and the provider
  instances, and no `config/*.php` is loaded (ADR-013).
- Deferred providers and `ProviderManifest` are withdrawn; the container
  defers (ADR-002).
- `HttpKernel` is a PSR-15 `RequestHandlerInterface` built from a handler
  and a middleware list (or `fromContainer()`); `HttpKernelAdapter`,
  `handleRequest()`, `addMiddleware()`, `prependMiddleware()`,
  `whenTerminating()`, `AbstractKernel`, `ConsoleKernel`, `KernelType`
  and `BootPhase` are withdrawn (ADR-006, ADR-010).
- The twelve integration bridges and the eight framework providers are
  withdrawn; each component's own provider replaces them (ADR-007).
- `AbstractDpo`, `CommandBus`, `QueryBus`, `AggregateRoot`,
  `DomainEvent`, the `app()`, `config()` and `trans()` helpers,
  `ApplicationTestCase`, `MockServiceProvider` and the `#[AsProvider]`,
  `#[Component]` and `#[AsMiddleware]` attributes are withdrawn (ADR-004,
  ADR-009).
- `Environment::fromResolver()` replaces `fromEnv()`; an unknown value
  throws instead of becoming `local` (ADR-008).
- Exceptions are built on kariricode/exception with codes `[FW_9300]` to
  `[FW_9322]` (FW 9300–9399): `FrameworkException` is the marker
  interface, `ConfigurationException` and `ProviderException` the
  classes. `FrameworkException` as a base class, `ApplicationException`,
  `BootstrapException`, `KernelException` and the string codes `FW-9000`
  to `FW-9042` are withdrawn (ADR-012).

**Fixed**

- The cache, logging and event providers probed class names the packages
  do not have (`Cache\CacheManager`, `Logging\LoggerFactory`,
  `EventDispatcher\EventDispatcher`): with kariricode/cache installed the
  cache was a no-op whose `set()` returned false, with kariricode/logging
  the logger a `NullLogger`, with kariricode/event-dispatcher the
  dispatcher dropped every event, without a word.
- With kariricode/dependency-injection installed, the tarball probed
  `DependencyInjection\Container` (the class is `Core\Container`) and ran
  on its own stub container.
- `APP_ENV=prod`, an empty value or any misspelling became `local`, with
  debug on; an unset variable did too.
- A misspelt provider class in `config/app.php` was skipped silently, and
  any error while reading the configuration was swallowed.
- Nothing stopped `register()` from resolving services, so a provider
  could depend on the order of the list.
- `HttpKernel` wrapped every exception of the pipeline in KernelException
  9023, repeating the original message: a NotFound from the router became
  a generic failure (500, not 404).
- `HttpKernel` resolved every middleware from the container on every
  request, and a failing middleware factory lost its cause.
- `ConsoleKernel` looked for `Console\Application`; with kariricode/console
  bound under `Core\Application` it threw "requires a Console\Application
  bound".
- The codes 9000–9099 collided with console 4.6.0 (9001–9007).

**Security**

- APP_ENV fails closed: unknown values are refused and an unset variable
  means production, so debug output is never turned on by a typo (OWASP
  ASVS 5.0 V13.4.2).
- No fail-open fallback: a missing or mismatched component is an error at
  boot, never a silent no-op (Spec V4.3.3 §8.3, §18).
- Exception messages carry no rejected value, path or nested message
  (E-047); the kernel installs no global error handler.
- No mutable static state: the process-wide singleton behind `app()` is
  gone (§12, §18).
- `path()` refuses `..` segments, absolute paths and NUL bytes.

**Added**

- `Application\RegistrationContainer`, which refuses `get()` while
  providers register (ADR-001), and `Application\BootReport`.
- `Application::path()`.
- `HttpKernel::fromContainer()`, resolving the handler and the
  middleware once, at boot.
- Quality gates through KaririCode Devkit 1.3.1 (ADR-011): PHPStan max on
  `src` and `tests`, Psalm level 1, PER-CS, complexity budgets, unit,
  integration and conformance suites, mutation testing, security and
  SBOM; CI on PHP 8.4 and 8.5.
- ADR-001 to ADR-013 (the tarball's six rewritten or superseded, seven
  new), SPEC-001 rewritten, README, SECURITY.md, CONTRIBUTING.md and the
  QD-V433 quality record. The tarball's QD-V40 record and its task list
  were not carried over: their claims described the withdrawn code.

### The 4.0.1 tarball (2026-03-08), never released

An application kernel with a two-phase bootstrap through five
bootstrappers, deferred providers, HTTP and console kernels, twelve
integration bridges and eight providers for other KaririCode packages,
DPO, CQRS and event-sourcing base classes, global helpers and a PHPUnit
test base.
