# The ecosystem map: where each component plugs into the kernel

The kernel names no component (ADR-003). Each component reaches it through
one of four doors: a **provider** the kernel boots, a **middleware** in a
slot of the HTTP pipeline, a **port** of kariricode/contract that the ARFA
core takes, or an **edge** that serves a flow behind another protocol,
which the adapters of the `Integration` namespace type for some of them.
This page maps the components of December 2026 to their doors, and what
is still missing ([ADR-021](../adr/ADR-021-the-ecosystem-integration.md),
[ADR-022](../adr/ADR-022-the-integration-adapters.md),
[ADR-023](../adr/ADR-023-the-protocol-edges.md)).

## Infrastructure

| Component | Door | Notes |
|---|---|---|
| kariricode/dependency-injection | the container | implements `BindableContainer`; compiles a container for production |
| kariricode/configurator, kariricode/dotenv | port `EnvironmentResolver` | `Environment::fromResolver()`; no provider yet |
| kariricode/logging | — | PSR-3 loggers; no provider yet |
| kariricode/observability | provider, middleware (`Correlation`, `Tracing`, `Metrics`), adapters `FlowTelemetry`, `BootTelemetry` | its PSR-3 adapter, tracer and metrics; the adapters export runs and boots |
| kariricode/error-handling | provider | the process net kariricode/runtime installs |
| kariricode/event-dispatcher | — | PSR-14; no provider yet |
| kariricode/cache | provider (needs its registry) | PSR-6 and PSR-16 |
| kariricode/class-discovery | provider | finds classes; the kernel does not scan |

## Processing (the DPO gateway)

| Component | Door | Notes |
|---|---|---|
| kariricode/sanitizer | provider, port `Sanitizer` | `Preparation::through()` |
| kariricode/validator | provider, port `Validator` | `Preparation::through()`; its `ValidationResult` becomes `PreparationError`s |
| kariricode/transformer | provider, port `Transformer` | `Preparation::through()` |
| kariricode/normalizer, serializer, mapper | provider | the encode side of an edge |
| kariricode/dataflow, processor-pipeline | provider (dataflow) | batch flows beside the request flow |

## Security and resilience

| Component | Door | Notes |
|---|---|---|
| kariricode/authenticator | middleware (`Authentication`) | no provider yet |
| kariricode/authorization | middleware (`Authorization`) | no provider yet |
| kariricode/tenancy | provider, middleware (`Tenancy`) | |
| kariricode/rate-limiter | provider (needs its registry), middleware (`Throttle`) | |
| kariricode/circuit-breaker | provider | reads the kernel's clock |
| kariricode/idempotency | middleware (`Application`, before the application's own, or on the routes that change something) | the key belongs to one caller of one tenant, so it comes after authentication and tenancy; a stored answer is given back without the handler, so it comes after authorization too |
| kariricode/saml | provider (needs its settings) | |

## Protocols and edges

| Component | Door | Notes |
|---|---|---|
| kariricode/runtime | provider; serves `HttpKernel` | FrankenPHP, RoadRunner, Swoole, PHP-FPM |
| kariricode/http | middleware (`Correlation`: `TrustedProxyMiddleware`; `Cors`, `ErrorBoundary`, `Transport`); `RouterRequestHandler` | no provider yet; the trusted proxy is the first of all, because tracing, CORS and rate limits read the address, scheme and host that it restores; it reads `Forwarded` unless you name another family of fields |
| kariricode/router | the handler behind `RouterRequestHandler` | no provider yet |
| kariricode/console | provider; adapter `FlowCommand` | a flow as a command, with sysexits' 65 for a rejected input |
| kariricode/cli | provider | |
| kariricode/grpc | adapter `FlowService` | the methods of a service as flows; a rejection is INVALID_ARGUMENT with its field violations |
| kariricode/graphql | adapter `FlowResolver` | a field resolved by a flow; a rejection is the field's error with its violations |
| kariricode/websocket | adapter `FlowMessageHandler` | each message through a flow; a rejection is the failure message with its errors |
| kariricode/sse | edge (`FlowEdge`) | no handler contract to adapt; `SseEvent::failure(Failure::invalid($result))` reports a rejected event |
| kariricode/rest-api, hateoas, openapi | provider (rest-api), middleware (`ErrorBoundary`; `Application`: `DeprecationMiddleware`) | `DeprecationMiddleware` marks the answers of the handler: in the route's own middleware list for some routes, in the slot for a whole version |
| kariricode/queue | provider; adapter `FlowJobHandler` | a flow as the handler of a job; a rejected input goes to the dead-letter queue at once |

## Data and messaging

| Component | Door | Notes |
|---|---|---|
| kariricode/orm | provider (needs its configuration) | reads the kernel's clock |
| kariricode/database, nosql, service-client | — | no provider yet |
| kariricode/async, eventloop | provider (async) | the promise port `AsyncPipeline` runs on |
| kariricode/email, webhook, notification | — | no provider yet |
| kariricode/template, i18n, calendar | provider (i18n needs its configuration), middleware (i18n: `Localization`) | |

## What the map shows

Twenty-five components have a provider. Discovery finds those that declare
it in their composer.json; cache, i18n, orm, rate-limiter, saml and template
do not, so the application lists theirs. The gaps are of two kinds:
providers that do not exist yet (http, router, logging, event-dispatcher,
configurator, authenticator, authorization, database), and the typed
adapters of the `Integration` namespace that the kernel does not have (the
HTTP stack and the runtime); the console,
the queue, the export to observability, gRPC, GraphQL and WebSocket have
theirs, and a rejected run is the ecosystem's `Failure` on every protocol
(ADR-023). Thirteen components also carry their
own `SystemClock`; the kernel's shared clock lets each of them read one
from the container instead.
