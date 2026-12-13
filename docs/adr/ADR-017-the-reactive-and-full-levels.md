# ADR-017: The Reactive and Full Levels of ARFA 1.3

## Status

Accepted in part — V4.5.0. Steps 1 and 2 are done: kariricode/contract
2.16.0 and kariricode/async 4.3.0, then this package's asynchronous
pipeline (ADR-018). Steps 3 and 4 stay proposed, and the package keeps
declaring ARFA 1.3 level 1. Proposed in V4.4.0.

## Date

2026-12-13

## Context

The package declares ARFA 1.3 level 1 (Core), and 4.4.0 covers its
checklist on every request/response protocol (ADR-016). ARFA 1.3 defines
two more levels:

- **Reactive (§6.3):** a Future or Promise that resolves once, composes in
  a chain and propagates errors; a non-blocking event loop, a declared
  dependency; the asynchronous pipeline of Algorithm 2, where each stage
  returns a Future and the error strategies act on the chain; non-blocking
  I/O drivers for the database, the HTTP client and the filesystem; and a
  way to detect a blocking call, which stops every fiber on the loop.
- **Full (§6.4):** all of Reactive, plus a worker-mode runtime;
  WebSocket, SSE and bidirectional streaming; metrics kept across requests
  (shared memory, Redis or equivalent); adaptive control that reconfigures
  the flow for later requests; and a leak test (Appendix D).

What the ecosystem has, on 2026-12-13:

| Requirement | Where it stands |
| --- | --- |
| Promise | kariricode/async's `Contract\Promise` (`then`, `catch`, `wait`), in that package, not in kariricode/contract |
| Event loop | kariricode/eventloop, under kariricode/async |
| Worker mode | kariricode/runtime: FrankenPHP, RoadRunner, Swoole |
| WebSocket, SSE | kariricode/websocket and kariricode/sse, each with its normalizer |
| Non-blocking drivers | not surveyed for the database, the HTTP client and the filesystem |
| Metrics across requests | none: `AdaptiveControl` reads one run, and `FlowResult::$next` dies with the request (level 1 by design) |

This package cannot require kariricode/async (ADR-003, Specification
§31), so an asynchronous pipeline here can only type against a promise
port in kariricode/contract, as the runtime types against the
error-handling port.

## Decision

Proposed, in this order, each step a release of its own:

1. kariricode/contract adds a promise port (resolve once, compose, propagate
   errors), and kariricode/async implements it.
2. This package adds the pipeline of Algorithm 2 against that port, next
   to `StatePipeline`, with the three error strategies on the chain, and an
   asynchronous `observe`. The synchronous core stays as it is.
3. A survey of the database, HTTP-client and filesystem packages for
   non-blocking drivers, and a check that reports a blocking call. Only
   then may an application, or a package whose own code needs it, declare
   level 2 (Specification §4: a component declares the level its own code
   needs).
4. For level 3: a port for metrics kept across requests, implemented over
   shared memory or Redis; adaptive control that carries `FlowResult::$next`
   to the next request of a worker; flows over WebSocket and SSE messages;
   a leak test under kariricode/runtime.

## Consequences

### Positive

- Each step is a release with its own checks, and the core every
  application uses today does not change.

### Negative

- Levels 2 and 3 depend on packages this one cannot require, so they need
  ports first, and their drivers are outside this package.

## Alternatives Considered

- **Require kariricode/async here.** Rejected by ADR-003: the kernel would
  pull the event loop into every application, including those on PHP-FPM.
- **A separate package that requires both this one and kariricode/async.**
  Kept open: it avoids the port, at the cost of one more package to
  release with each of them.

## References

- ARFA 1.3 §6.3, §6.4, Algorithm 2 and Appendix D.
- Specification §4 and §31; ADR-003, ADR-015, ADR-016.
- kariricode/async `Contract\Promise`; kariricode/contract ADR-012 (a port
  between packages that cannot require each other).
