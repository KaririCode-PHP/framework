# What the kernel leaves to the components

The kernel is the application and its boot, the environment, the HTTP
kernel and its exceptions, plus the parts of the ARFA 1.3 Core that no
component implements: the state, the pipeline over it, the DPO gateway and
the adaptive rules ([ADR-015](../adr/ADR-015-arfa-core.md)). It has no
router, no console, no configuration loader, no bridge to another package
and no global helper. This page explains why it is that small, where each
of those things lives instead, and what that asks of an application.

## Each component brings its own provider

An application of the ecosystem uses components: a cache, a router, tenancy,
a circuit breaker, the runtime. Each of them ships a `ServiceProvider` of
kariricode/contract that knows how to configure that component. The kernel
boots whatever providers it is given and knows none of them.

It was not always so. The 4.0.1 line carried twelve bridges and eight
providers of its own, one per package it wanted to integrate, each guessing
at the other package's API and degrading to a no-op when the guess was wrong,
which against the real packages was most of the time. A component's API is
best known by the component, which also changes it; a copy of that knowledge
in the kernel goes stale silently. So the providers moved to the components
([ADR-007](../adr/ADR-007-bridges-and-providers-withdrawn.md)), and the kernel
and the components now depend on one package, kariricode/contract, and not on
each other ([ADR-003](../adr/ADR-003-dependencies.md)).

```text
              kariricode/contract
           ServiceProvider, BindableContainer,
           EnvironmentResolver, exception families
             ▲                          ▲
             │                          │
   kariricode/framework        each component: cache, http,
   boots any provider          runtime, tenancy, … ships a provider
             ▲                          ▲
             └────────── the application lists them ──────────┘
```

## What was withdrawn, and where it lives now

| Withdrawn from the kernel | Where it is now | Record |
| --- | --- | --- |
| Bridges and the kernel's own providers | the components' providers | [ADR-007](../adr/ADR-007-bridges-and-providers-withdrawn.md) |
| Bootstrappers and configuration files | the entry script passes configuration to each provider's constructor | [ADR-013](../adr/ADR-013-bootstrappers-withdrawn.md) |
| The global error and exception handlers (`SetupExceptionHandling`) | kariricode/error-handling's provider binds the process-level net, and kariricode/runtime's `run()` installs it ([Serve the application](../how-to/serve-with-kariricode-runtime.md#report-every-failure-once)) | [ADR-013](../adr/ADR-013-bootstrappers-withdrawn.md) |
| Deferred providers and their manifest | kariricode/dependency-injection's `DeferredProvider` | [ADR-002](../adr/ADR-002-deferred-providers.md) |
| The console and queue kernels | the console package's application, run from the container | [ADR-010](../adr/ADR-010-console-and-queue-kernels.md) |
| `app()`, `config()`, `trans()` and their static singleton | the container the application holds | [ADR-009](../adr/ADR-009-patterns-and-helpers.md) |
| `AbstractDpo`, the command and query buses, `AggregateRoot` | a plain `final readonly class`; components to come, designed without naming conventions | [ADR-009](../adr/ADR-009-patterns-and-helpers.md) |
| `ApplicationTestCase` | a test that boots the application ([Test an application](../how-to/test-an-application.md)) | [ADR-009](../adr/ADR-009-patterns-and-helpers.md) |

## No global state

The global helpers deserve a word, because their absence is felt first. A
helper such as `app()` reads a process-wide object; any code can call it, so
any code can depend on anything, invisibly, and two applications cannot live
in one process, which a test suite needs. On a runtime that keeps the process
between requests, a global is also the easiest place for one request's state
to reach the next.

Without them, a service receives what it needs through its constructor, from
the container that a provider configured. The dependencies are in the
signatures, a test builds the service with doubles, and each test boots its
own application.

## What it asks of an application

An application assembles more explicitly: its entry script, the composition
root, lists the providers of the components it uses, passes each its
configuration, and builds the HTTP kernel from the container. That list is
also the one place to read to know what the application is made of. The
[tutorial](../tutorials/first-application.md) builds the smallest one, and
[Serve the application with kariricode/runtime](../how-to/serve-with-kariricode-runtime.md)
a production one.

## Further reading

- [Why mistakes stop the boot](fail-at-boot.md): what failing open cost the
  4.0.1 line.
- [Why the boot has two phases](two-phase-boot.md): how the providers of
  independent components can depend on each other.
- kariricode/contract's ADR-005: why providers live with the components.
