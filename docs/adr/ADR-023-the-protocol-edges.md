# ADR-023: The Protocol Edges: gRPC, GraphQL and WebSocket, and a Rejection as the Ecosystem's Failure

## Status

Accepted — 6.3.0 (the edges ADR-021 and ADR-022 left for a later release)

## Date

2026-12-18

## Context

6.2.0 adapted flows to the console, the queue and observability
(ADR-022) and left the protocol edges of ADR-021 for later: gRPC, GraphQL,
WebSocket and SSE. Each of those packages already speaks the ecosystem's
error model, KaririCode Specification ADR-001: kariricode/exception 2.1's
`Failure` classifies a failure once, and each protocol encodes it in its
own terms. kariricode/grpc's `Status::of()` gives INVALID_ARGUMENT with a
FieldViolation detail per error, kariricode/websocket's `Message::failure()`
writes `{"error": {"code", "message", "errors"}}`, kariricode/sse's
`SseEvent::failure()` an `error` event with the same fields, and
kariricode/http's `ProblemDetails::encode()` an RFC 9457 body. `Failure::invalid()` builds the
Validation failure from kariricode/contract's `ValidationResult`, whose
errors are the contract's `ValidationError` (field, code, message).

The framework's `PreparationError` already had that shape and
`FlowResult` that meaning, but neither implemented the contract's
interfaces, so an application rebuilt the errors of a rejected run for
each protocol. GraphQL reports an error only for a resolver that throws:
an exception that is kariricode/graphql's `ClientSafe` shows its message
and extensions, and any other becomes "Internal server error." unless
`Failure::of()` takes it for a client fault, which carries no field
errors.

### Prior Art

- KaririCode Specification ADR-001 (the protocol-agnostic error model) and
  kariricode/exception's ADR-005 (`Failure`).
- Google AIP-193 and google/rpc/error_details.proto: BadRequest field
  violations.
- GraphQL October 2021 §7.1.2: an error's `extensions`; the field whose
  resolver failed is null.
- kariricode/websocket's handling of a handler that throws: the server
  answers with `Message::failure()` or closes, by the failure's family.

## Decision

- **A rejected run is the contract's `ValidationResult`.** `FlowResult`
  implements it, with `$isValid` false for a rejected input, and
  `PreparationError` implements the contract's `ValidationError`. So
  `Failure::invalid($result)` is the failure of any rejected run, and every
  protocol package encodes it; a completed run is refused there
  (`InvalidFailureException`), as kariricode/exception decides. The
  framework requires kariricode/exception `^2.1`, the release with
  `Failure`.
- **gRPC.** `Integration\Grpc\FlowService` is a kariricode/grpc 6
  `ServiceHandler` with a name and an edge per method, each decoding the
  call's `GrpcRequest`. A method without an edge answers UNIMPLEMENTED, as
  the contract asks. `FlowService::reply()` builds the encoder: OK with the
  message the application encodes for a completed run, and
  `Status::of(Failure::invalid($result))` for a rejected one. An encoder
  that answers no `GrpcResponse` is `NotAGrpcResponseException` (9372,
  Configuration).
- **GraphQL.** `Integration\GraphQL\FlowResolver` is a kariricode/graphql 6
  `Resolver` whose edge decodes a `GraphQLCall` (the parent value, the
  arguments, the context and the `ResolveInfo`). `FlowResolver::data()`
  builds the encoder: the value the application shapes for a completed
  run; for a rejected one it throws `InputRejectedException` (9373,
  Validation), which is `ClientSafe`: the field is null and its error
  carries the fixed message "The input was rejected." and the extensions
  `code` (`VALIDATION`), `reason` (`FW_9373`) and `errors`, each with its
  field, code and message, the shape kariricode/websocket gives a failure.
  Being `ClientSafe`, the class loads only where kariricode/graphql is
  installed, like the adapters.
- **WebSocket.** `Integration\WebSocket\FlowMessageHandler` is a
  kariricode/websocket 6 `MessageHandler` whose edge decodes a
  `WebSocketCall` (the connection and the message) for each whole message.
  `FlowMessageHandler::reply()` builds the encoder: it sends the message
  the application builds for a completed run, if any, and
  `Message::failure(Failure::invalid($result))` for a rejected one. The
  other events do nothing: the server answers what a stage throws by its
  family.
- **SSE and HTTP need no adapter.** A subscription is a route whose
  handler loops over an `Emitter`, with no handler contract to implement:
  a flow serves each event, and `SseEvent::failure(Failure::invalid($result))`
  reports a rejected one. `FlowHandler` already serves HTTP; its encoder
  answers a rejection with `ProblemDetails::encode(Failure::invalid($result))`.
  The guides show both.
- **Codes.** 9372 `NotAGrpcResponse` and 9373 `InputRejected`, in the
  adapters' 9370–9379.
- **composer.json.** kariricode/grpc, graphql and websocket join
  `suggest`, `require-dev` (`^6.0`) and `conflict` (`<6.0 || >=7.0`), as in
  ADR-022.
- **The lane.** `framework-integration` also counts 100 gRPC calls through
  a `FlowService` and 100 WebSocket messages through a
  `FlowMessageHandler` per pass.

## Consequences

### Positive

- A rejection reads the same on every protocol, with every field error,
  because each package encodes the one `Failure` the run gives.
- A gRPC service, a GraphQL field or a WebSocket endpoint is a flow in one
  expression, and its business logic stays in the flow (ARFA 1.3 P4).

### Negative

- `InputRejectedException` sits in `src/Exception` and needs
  kariricode/graphql to load; a tool that loads every class of the package
  without graphql installed fails on it.
- Three more packages join `conflict`, with the cost ADR-022 states.
- A GraphQL rejection nulls its field: a schema that returns errors as
  data (a `userErrors` field) writes its own encoder.

## Alternatives Considered

- **A framework encoder per protocol for the rejection**: it would repeat,
  and drift from, what each package already encodes; rejected for the
  contract's interfaces and `Failure::invalid()`.
- **`FlowResult::failure()`**: a method of the ARFA core naming
  kariricode/exception's model; implementing the contract's
  `ValidationResult` keeps the core on the contract and lets any consumer
  of validation results take a run.
- **Returning the rejection from the GraphQL resolver**: the executor
  treats a returned Throwable as thrown, so it changes nothing; throwing is
  plainer.
- **An SSE adapter**: kariricode/sse has no handler contract to implement;
  revisited if it gets one.

## References

- KaririCode Specification ADR-001; kariricode/exception ADR-005;
  kariricode/grpc ADR-001, ADR-007; kariricode/graphql ADR-005;
  kariricode/websocket ADR-002.
- ADR-016; ADR-019; ADR-021; ADR-022.
- Google AIP-193: https://google.aip.dev/193
- GraphQL October 2021, §7.1.2 Errors:
  https://spec.graphql.org/October2021/#sec-Errors
- RFC 6455, §7: https://www.rfc-editor.org/rfc/rfc6455#section-7

## Amendment — 6.7.0 (2027-01-01): kariricode/grpc 7 and kariricode/http 7

- **Both majors are accepted.** `require-dev` takes kariricode/http `^6.3 || ^7.0` and
  kariricode/grpc `^6.1 || ^7.0`, and `conflict` names kariricode/grpc `<6.1 || >=8.0`. grpc 6
  asks for http 6, so an application with the framework and grpc gets http 7 only together with
  grpc 7: a conflict with grpc 7 would have kept http 7 out.
- **No code changes.** The framework uses none of the types that http 7 changes, and
  `FlowService` uses `ServiceHandler`, `GrpcRequest`, `GrpcResponse` and `Status`, which grpc 7
  keeps.
