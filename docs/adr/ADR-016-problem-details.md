# ADR-016: Exceptions Answered as Problem Details

## Status

Accepted — V4.4.0 (`ProblemDetailsMiddleware` is `@experimental`)

## Date

2026-12-12

## Context

kariricode/contract gives every ecosystem exception one family and says
which status the HTTP edge answers for it: Validation 422, NotFound 404,
Protocol 400, Configuration and ContainerFailure 500, Runtime 503 with
Retry-After when the delay is known and 500 otherwise. The kernel lets
exceptions through unchanged so that their family survives (ADR-006), and
kariricode/runtime answers every one of them with a generic 500 after
logging it (its ADR-004). Nothing in between reads the family: a rejected
input, a missing order and a dead database all reach the client as 500,
and `FlowHandler` and `Preparation` (ADR-015) add exceptions of their own.
kariricode/http 4.1 has no error middleware either.

### Prior Art

- RFC 9457, Problem Details for HTTP APIs (obsoletes RFC 7807): the
  `application/problem+json` body with `type`, `title`, `status` and
  `detail`; `about:blank` when the status says everything.
- OWASP ASVS 5.0 V16.5.1 and CWE-209: a generic message for unexpected
  errors, never internal data.
- Mezzio's ProblemDetails and Symfony's ErrorRenderer: the same mapping
  done in middleware or a listener, with the detail shown only in debug.

## Decision

- `Http\ProblemDetailsMiddleware`, a PSR-15 middleware for the outermost
  layer of `HttpKernel`. It catches every Throwable of the layers inside
  it and answers with the status the family names; an exception of no
  family, an `Error` included, is 500.
- The body is RFC 9457 with `type: about:blank`, the RFC 9110 reason
  phrase as `title`, the status and a `detail`. A 4xx carries the
  exception's message, which describes what the caller can correct and
  never repeats the rejected value (Spec E-047); a 5xx carries a generic
  detail unless `$debug` is set.
- A `CallNotPermittedException` that knows its delay is 503 with
  `Retry-After`; without a delay it is 500, as the contract says.
- A `report` closure receives each exception answered with a 5xx, so the
  application logs it with its own logger; the kernel still requires no
  logger.
- Responses come from PSR-17 factories, so `require` adds
  psr/http-factory ^1.1 (interfaces only), amending ADR-003.

## Consequences

### Positive

- A client gets 422, 404 or 400 with a reason it can act on instead of a
  500, and a 5xx never shows an internal message outside debug.
- The mapping lives in one place and follows the contract's families,
  so a component's exception needs no HTTP code of its own.

### Negative

- One more PSR package in `require`.
- The detail of a 4xx is the exception's message: a component that puts
  internal data in a Validation, NotFound or Protocol message exposes it.
  The families' contract forbids that, and the kernel cannot check it.
- Validation errors are one `detail`, not a list per field: an
  application that wants RFC 9457's `errors` extension answers the
  rejection itself, as `FlowHandler`'s encoder does.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Leave it to kariricode/runtime | it serves any handler and has no reason to know the contract's families; its 500 is the safe default when this middleware is absent |
| A closure that builds the response, as `FlowHandler` does | every application would write the same mapping and the same body; the factories are a standard interface that every PSR-7 implementation ships |
| Show the message of every exception | a 5xx message can quote SQL, paths or keys (CWE-209) |
| A `title` per family instead of the reason phrase | RFC 9457 §4.2.1 asks `about:blank` problems to use the status phrase |
| Require psr/log for reporting | the closure costs no dependency and takes any logger |

## References

- IETF RFC 9457, Problem Details for HTTP APIs, §3 and §4.2.1.
- IETF RFC 9110, HTTP Semantics, §10.2.3 (Retry-After) and §15.
- PHP-FIG PSR-15 (middleware) and PSR-17 (HTTP factories).
- kariricode/contract: the Exception families and
  `Resilience\CallNotPermittedException`.
- OWASP ASVS 5.0, V16.5.1; MITRE CWE-209.
- ADR-003, ADR-006 and ADR-015 of this package.
