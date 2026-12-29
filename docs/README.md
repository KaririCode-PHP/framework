# Documentation

## Guides

The guides follow the four needs of a reader: to learn, to get a task done,
to understand a design, and to look a fact up. Every PHP example in them runs
as written, except those marked `// illustrative`, which say what they need.

| Kind | Guide | What it gives you |
| --- | --- | --- |
| Tutorial | [Build your first application](tutorials/first-application.md) | A handler, a provider, the boot, a middleware and a server |
| How-to | [Write a service provider](how-to/write-a-service-provider.md) | Binding, wiring, the errors, deferred providers |
| How-to | [Declare services with attributes](how-to/declare-services-with-attributes.md) | Services found in `src/`, and compiled for production |
| How-to | [Choose the environment](how-to/choose-the-environment.md) | `APP_ENV` through a resolver, what fails, `isDebug()` |
| How-to | [Build the HTTP pipeline](how-to/build-the-http-pipeline.md) | Middleware order, the kernel from the container, errors as responses |
| How-to | [Test an application](how-to/test-an-application.md) | A fresh boot per test, test doubles, requests in memory |
| How-to | [Serve the application with kariricode/runtime](how-to/serve-with-kariricode-runtime.md) | The production composition root and worker rules |
| How-to | [Run input through the ARFA flow](how-to/run-input-through-the-arfa-flow.md) | State and retention, error strategies, the DPO gateway, adaptive rules |
| How-to | [Serve a flow on any protocol](how-to/serve-a-flow-on-any-protocol.md) | `FlowEdge` for the command line, gRPC and GraphQL; the console, queue, gRPC, GraphQL and WebSocket adapters; exporting each run, by hand or with `FlowTelemetry`; the same edge on an event loop |
| Explanation | [Why the boot has two phases](explanation/two-phase-boot.md) | Order independence, the enforced rule, failed boots |
| Explanation | [Why mistakes stop the boot](explanation/fail-at-boot.md) | Failing closed, and messages safe to show |
| Explanation | [What the kernel leaves to the components](explanation/what-the-kernel-leaves-out.md) | Providers in the components, no global state |
| Explanation | [The cost of the ARFA core](explanation/the-cost-of-the-arfa-core.md) | What the state, its hash and its history cost, measured |
| Explanation | [The ecosystem map](explanation/the-ecosystem-map.md) | Where each component plugs into the kernel, and what is missing |
| Explanation | [ARFA integrity experiment](explanation/arfa-integrity.md) | What the hash of each version costs by size of the data, measured |
| Explanation | [Array isolation experiment](ARFA-PAYLOAD-ISOLATION-EXPERIMENT.md) | Why a state detects a change made through a reference and does not prevent it |
| Reference | The docblocks of `src/`, published as the API reference of the [KaririCode portal](https://kariricode.org/) | Every public type and member |

## Specification and quality

- [SPEC-001: kariricode/framework](spec/SPEC-001-framework.md)
- [QD-V4110-COMPLIANCE](quality/QD-V4110-COMPLIANCE.md): gate results of 6.6.1 against Specification 4.11.0
- [QD-EXCEPTION3-MIGRATION](quality/QD-EXCEPTION3-MIGRATION.md), the record of 6.6.0;
  [QD-V480-COMPLIANCE](quality/QD-V480-COMPLIANCE.md), the one of 6.0.0 to 6.5.0; [QD-V460-COMPLIANCE](quality/QD-V460-COMPLIANCE.md),
  the record of 5.0.0, and [QD-V433-COMPLIANCE](quality/QD-V433-COMPLIANCE.md),
  the record of 4.1.0

## Architecture decision records

| Record | Decision |
| --- | --- |
| [ADR-001](adr/ADR-001-two-phase-boot.md) | Two-phase boot, enforced |
| [ADR-002](adr/ADR-002-deferred-providers.md) | Deferred providers belong to the container |
| [ADR-003](adr/ADR-003-dependencies.md) | Dependencies through kariricode/contract, nothing looked up by name |
| [ADR-004](adr/ADR-004-attribute-discovery.md) | Attribute-driven discovery |
| [ADR-005](adr/ADR-005-bindable-container.md) | BindableContainer |
| [ADR-006](adr/ADR-006-http-kernel.md) | The HTTP kernel is a PSR-15 handler built once |
| [ADR-007](adr/ADR-007-bridges-and-providers-withdrawn.md) | The integration bridges and the framework's providers are withdrawn |
| [ADR-008](adr/ADR-008-environment-fails-closed.md) | The environment fails closed |
| [ADR-009](adr/ADR-009-patterns-and-helpers.md) | Patterns, helpers and the test base leave the kernel |
| [ADR-010](adr/ADR-010-console-and-queue-kernels.md) | The console and queue kernels are withdrawn |
| [ADR-011](adr/ADR-011-toolchain-through-kcode.md) | Quality gates through KaririCode Devkit |
| [ADR-012](adr/ADR-012-coded-exceptions.md) | Coded exceptions in FW 9300–9399 |
| [ADR-013](adr/ADR-013-bootstrappers-withdrawn.md) | The bootstrapper chain is withdrawn |
| [ADR-014](adr/ADR-014-runnable-guides.md) | Guides whose examples run, with the container they need |
| [ADR-015](adr/ADR-015-arfa-core.md) | The kernel implements the ARFA 1.3 Core |
| [ADR-016](adr/ADR-016-flows-on-every-protocol.md) | Flows on every protocol, and the export of each run |
| [ADR-017](adr/ADR-017-the-reactive-and-full-levels.md) | The Reactive and Full levels of ARFA 1.3 (steps 1 and 2 done; 3 and 4 proposed) |
| [ADR-018](adr/ADR-018-the-asynchronous-pipeline.md) | The asynchronous pipeline, on kariricode/contract's promise port |
| [ADR-019](adr/ADR-019-one-class-per-failure.md) | One final class per failure |
| [ADR-020](adr/ADR-020-the-kernel-lane.md) | An instruction lane for the HTTP kernel |
| [ADR-021](adr/ADR-021-the-ecosystem-integration.md) | The ecosystem integration: discovery, slots and ports |
| [ADR-022](adr/ADR-022-the-integration-adapters.md) | The Integration adapters: console, queue and observability |
| [ADR-023](adr/ADR-023-the-protocol-edges.md) | The protocol edges: gRPC, GraphQL and WebSocket, and a rejection as the ecosystem's Failure |
| [ADR-024](adr/ADR-024-a-run-that-throws-is-observed.md) | A run that throws reaches the telemetry, and the caller |
| [ADR-025](adr/ADR-025-a-job-the-encoder-does-not-settle.md) | A job the encoder does not settle fails, permanently |
| [ADR-026](adr/ADR-026-a-refusal-keeps-its-family.md) | A refusal of a stage keeps its family |
| [ADR-027](adr/ADR-027-a-refusal-is-an-answer-of-the-command.md) | A refusal is an answer of the command: its message and its exit code |
