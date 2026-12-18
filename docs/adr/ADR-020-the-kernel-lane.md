# ADR-020: An Instruction Lane for the HTTP Kernel

## Status

Accepted — 6.0.0

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §13.4 (E-078) keeps the speed of a component
on the request path with instruction lanes that Valgrind counts, in the
`opcache` and `jit` modes, against a committed baseline. The framework had
one lane, `arfa-core`, in the `opcache` mode only: the workload behind the
cost of the ARFA core that the documentation states. Every request an
application serves passes through `HttpKernel`, whose middleware chain no
lane measured.

## Decision

- A second lane, `framework-kernel` (`tools/quality/lane-kernel.php`): a pass
  sends 100 requests, built before the passes, through an `HttpKernel` with
  five PSR-15 middleware, each adding a request attribute or a response
  header, and a handler that answers with a JSON response of
  kariricode/http. It checks the headers of every response.
- Both lanes run in the `opcache` and `jit` modes, with a tolerance of 1%,
  through `composer perf-cachegrind` (`kcode perf:cachegrind`).
- CI does not run Valgrind: the quality record states the counts of a local
  run on the PHP build of the baseline, and `composer perf-cachegrind`
  repeats them.

## Consequences

### Positive

- A change that slows the kernel or the ARFA core by more than 1% fails a
  lane before it ships, under the JIT as under OPcache.

### Negative

- The kernel lane counts the work of kariricode/http's messages too; a new
  release of it in the lock means a new baseline, recorded with its reason.

## Alternatives Considered

- **Build the requests inside the pass.** Rejected: the work of
  kariricode/http's request factory would hide the kernel's.
- **A lane per flow.** Rejected: `arfa-core` already runs the state pipeline
  and adaptive control that flows use.

## References

- KaririCode Specification 4.8.1 §13.4; erratum E-078.
- ADR-006; ADR-015.
