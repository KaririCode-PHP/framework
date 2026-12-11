# Why mistakes stop the boot

The kernel refuses to start an application it cannot run as configured: a
typo in `APP_ENV`, a middleware the container cannot build, a provider that
throws, a base path that is not a directory. Each one stops the boot with a
coded exception, before the first request. This page explains that choice, the
defects that led to it, and how the messages are written so that the errors
can be shown and logged safely.

## What failing open cost

The 4.0.1 line of this package tried to keep running whatever happened. It
reached the other KaririCode packages by probing for class names and methods
and, when a probe failed, put a stub in their place: a cache whose `set()`
stored nothing, a logger that dropped every line, an event dispatcher that
delivered nothing. Run against the real packages, most of the names it probed
did not exist, so every installation ran on the stubs, and nothing said so
([ADR-003](../adr/ADR-003-dependencies.md)). A value of `APP_ENV` it did not
know, such as `prod`, and an unset one both meant `local`, with debug output
on. Its HTTP kernel resolved each middleware
again on every request and wrapped every exception in one generic error, so a
"not found" became a 500 ([ADR-006](../adr/ADR-006-http-kernel.md)).

Each of these is a configuration mistake turned into wrong behaviour in
production, found late, by someone else.

## Failing closed, at boot

The kernel now checks what it is given when it is given it, and stops:

| Mistake | When it is found | Code |
| --- | --- | --- |
| The base path is not an absolute path to a readable directory | `Application::create()` | 9300 |
| A provider entry is not a provider, or is listed twice | `Application::create()` | 9301, 9302 |
| `APP_ENV` names no environment | `Environment::fromResolver()` | 9303 |
| A service is resolved while providers register | `boot()` | 9311, in 9312 |
| A provider throws | `boot()` | 9312, 9313 |
| The container boots a second application, or a boot after a failed one | `boot()` | 9310 |
| The kernel's handler or a middleware is of the wrong kind, or cannot be built | `HttpKernel::fromContainer()` | 9320 to 9322 |
| A path leaves the base path | `Application::path()` | 9304 |

Two choices make the boot the place where these surface:

- **Nothing is looked up by name.** The kernel types against
  kariricode/contract and PSR-15 and receives objects. It never asks whether a
  class or a method exists, and never substitutes anything: what is missing is
  an error, not a stub.
- **The pipeline is resolved once, when the kernel is built.** A wrong service
  id in the middleware list fails at the start of the process, not at the
  first request that would reach that middleware.

Under a worker runtime the boot runs when a worker starts, so a worker that
cannot boot serves nothing, rather than serving with a broken configuration.
Under PHP-FPM, where each request boots, the request fails, and the log holds
the exception with its code.

The unset variable is the one case that does not stop: no `APP_ENV` means
production. That is also failing closed. Of the four environments, production
is the one without debug output, so the default that can only be wrong in one
direction is the one that hides details
([ADR-008](../adr/ADR-008-environment-fails-closed.md)).

## Messages that can be shown

A configuration error tends to be read in places nobody planned for: an error
page, a CI log, a ticket. So the kernel writes its messages to be safe
anywhere ([ADR-012](../adr/ADR-012-coded-exceptions.md)):

- They name the variable, the class or the service id, never the rejected
  value. `APP_ENV=pr0duct10n` produces "The environment variable "APP_ENV"
  must be local, testing, staging or production": a value that happened to be
  a secret pasted into the wrong variable does not reach the log.
- They never repeat a path, or the message of another exception, which may
  quote a value. The cause is the previous exception, for the logs that are
  meant to hold it.
- Each carries its code twice: in the message, as `[FW_9303]`, for a person
  reading a log, and as a `FrameworkCode` case in `$errorCode`, for code that
  reacts to it.

Every exception of the kernel implements kariricode/contract's families
(`Configuration` for the configuration codes, `ContainerFailure` for a provider
that failed), so the runtime and the error middleware of an application
handle them like those of any other component.

## The cost

A kernel that fails closed is stricter in development: a stale middleware id
that a lenient kernel would carry until someone requests that route stops the
next start. That is the intended trade: the error comes earlier, at a
predictable point, with a code and a message that says what to fix.

## Further reading

- [Choose the environment](../how-to/choose-the-environment.md) and
  [Build the HTTP pipeline](../how-to/build-the-http-pipeline.md): the checks
  in practice.
- [Why the boot has two phases](two-phase-boot.md): the provider errors.
- The README's [Errors](../../README.md#errors) table: every code.
