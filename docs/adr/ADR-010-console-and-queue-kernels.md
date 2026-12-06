# ADR-010: The Console and Queue Kernels Are Withdrawn

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball's `ConsoleKernel` looked for `KaririCode\Console\Application`
or a `console` binding and called `run()` through `method_exists()`. The
console package's application is `KaririCode\Console\Core\Application`,
so with kariricode/console installed and bound under that class the
kernel threw "ConsoleKernel requires a Console\Application bound", wrapped
again in 9023. The queue kernel reused the console kernel; kariricode/queue
is not released.

### Prior Art

- kariricode/console's `ConsoleServiceProvider`, which binds its
  `Core\Application`.

## Decision

- 4.1.0 ships the HTTP kernel only. A console entry script boots the
  application and runs the console package's application from the
  container: `$application->container->get(Application::class)->run($argv)`.
- A queue kernel is designed with kariricode/queue's release.

## Consequences

### Positive

- No kernel guesses at a package it does not depend on.

### Negative

- The console entry script calls the console package directly.

## Alternatives Considered

- **Fix the class name:** the kernel would still call `run()` without a
  type, and add nothing the console package's application does not do.

## References

- kariricode/console README; ADR-003; ADR-006.
