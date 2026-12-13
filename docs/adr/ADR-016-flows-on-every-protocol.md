# ADR-016: Flows on Every Protocol, and the Export of Each Run

## Status

Accepted — V4.4.0

## Date

2026-12-13

## Context

ARFA 1.3 §6.2 asks, at the Core level the package declares, for a protocol
abstraction of the request/response protocols: HTTP, CLI, gRPC unary and
GraphQL queries and mutations; Appendix D checks that a protocol adapter
decodes and encodes round trip. Up to 4.3, only HTTP had an edge for a
`Flow`: `FlowHandler`, a PSR-15 handler. kariricode/router's normalizers
route a request of HTTP, gRPC, GraphQL, WebSocket and SSE, and from
kariricode/console 4.8 a command line (its ADR-018), but nothing ran a
flow behind the native request of those protocols.

The protocol packages cannot depend on this package (ADR-003, Specification
§31). A flow port in kariricode/contract would let each of them ship an
edge, but the decode and encode steps are the application's: what a
protobuf message, a GraphQL argument list or a command line means for a
given flow is not the protocol's knowledge.

ARFA 1.3 also recommends, at the Core level, observability with
synchronous export (§10). Each run is measured (`PipelineRun`), and the
application had no place to hand the measurements to its telemetry.

## Decision

- `Flow\FlowEdge` serves a flow on any protocol: `handle(mixed $request):
  mixed` decodes the native request with the application's closure, runs
  the flow, and encodes the result with the application's closure. A gRPC
  service method, a GraphQL resolver or a console command calls it.
- `FlowEdge` and `FlowHandler` take an `observe` closure, which receives the
  `FlowResult` and the request once per call, after the flow and before
  the encoder: the synchronous export of ARFA 1.3 §10, to
  kariricode/observability or any other sink.
- No flow port in kariricode/contract: the edge carries no protocol, so one
  class serves every protocol, and the dependency still points from the
  application to this package.
- The ARFA core leaves `@experimental`: its public API was reviewed type by
  type against the naming rules (§16), the antipatterns (§18) and the
  budgets (§13), which the conformance suite enforces, and read for names
  that would be hard to keep; nothing changed. From 4.4.0 the promise of
  §32.3 covers it.

## Consequences

### Positive

- The same flow answers a request, an RPC, a GraphQL operation and a
  command, and the suites check the round trip of each.
- Each run can reach the application's telemetry without a dependency
  here.
- Applications can build on the ARFA core under the compatibility promise.

### Negative

- Each application writes the decode and encode closures of its
  protocols; a protocol package does not ship them.
- `observe` runs inside the request: a slow sink slows the answer. ARFA
  keeps asynchronous export for the Reactive level (§6.3).

## Alternatives Considered

- **A flow port in kariricode/contract, implemented by each protocol
  package.** Rejected for now: the protocol packages would still take the
  application's decode and encode closures, so each would hold a copy of
  this edge.
- **Observability inside `Flow::run()`.** Rejected: the flow stays a value
  with no side channel, and the edge is where a request meets the
  application's services.

## References

- ARFA 1.3 §3.3, §6.2, §6.3, §7, §10 and Appendix D.
- kariricode/router `RequestNormalizer`; kariricode/console ADR-018.
- ADR-003, ADR-006, ADR-015.
