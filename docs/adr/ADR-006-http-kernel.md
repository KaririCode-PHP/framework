# ADR-006: The HTTP Kernel Is a PSR-15 Handler Built Once

## Status

Accepted — V4.1.0 (rewrites the 4.0.1 tarball's ADR-006)

## Date

2026-12-06

## Context

The tarball's `Kernel::handle(mixed): mixed` could not be a PSR-15
handler, so `HttpKernel` added `handleRequest()` and an adapter. Run
against the real packages, its pipeline rebuilt itself on every request,
resolving each middleware from the container again (two requests built a
non-singleton middleware twice), and it wrapped every exception of the
pipeline in KernelException 9023, "Unhandled exception in HTTP kernel:
<the original message>": a NotFound from the router became a generic
failure (500 instead of 404), the original message, with whatever it
quoted, was repeated, and a middleware whose factory failed lost its
cause.

### Prior Art

- PHP-FIG PSR-15, request handlers and middleware.
- kariricode/runtime serves any `RequestHandlerInterface` and answers an
  exception with a generic 500 after logging it (its ADR-004).
- kariricode/http's `MiddlewareDispatcher`, a pipeline with `pipe()`.

## Decision

- `HttpKernel` implements `RequestHandlerInterface` and nothing else; no
  protocol-agnostic `Kernel` contract with `mixed`.
- The pipeline is composed in the constructor as nested immutable
  `MiddlewareHandler` layers, outermost first, in front of one request
  handler. `fromContainer()` resolves the handler and each middleware id
  once, when the kernel is built, and refuses a service of the wrong kind
  (9320, 9321) or one the container cannot build (9322, its exception
  kept as the previous one).
- Exceptions from the pipeline reach the caller unchanged, so the
  runtime or an error middleware maps the kariricode/contract family.
- The kernel installs no error or exception handler; kariricode/runtime
  owns error responses and logging.

## Consequences

### Positive

- One object serves every request of a worker; nothing is resolved per
  request, and a wrong middleware id fails the boot, not the first
  request.
- 404 stays 404: the family of an exception survives the kernel.

### Negative

- Middleware cannot be added after the kernel is built; build another
  kernel.

## Alternatives Considered

- **Use kariricode/http's `MiddlewareDispatcher`:** a hard dependency on
  http and router, and a mutable `pipe()`; it can still sit inside the
  kernel as the request handler.
- **Keep a generic `Kernel` with `mixed`:** loses PSR-15 typing for the
  one protocol it served.

## References

- PSR-15; kariricode/runtime ADR-004; kariricode/http README; ADR-012.
