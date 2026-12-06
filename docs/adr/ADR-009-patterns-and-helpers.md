# ADR-009: Patterns, Helpers and the Test Base Leave the Kernel

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball also carried an `AbstractDpo` with a `validate()` hook and a
`__toString()`, a `CommandBus` and a `QueryBus` that found handlers by
naming convention and checked them with `method_exists()`, an
`AggregateRoot` that routed events to `apply<Event>()` methods by name, the
global helpers `app()`, `config()` and `trans()` over a process-wide static
singleton, and an `ApplicationTestCase` extending PHPUnit's `TestCase`.

### Prior Art

- Spec V4.3.3 §5.1: a DPO has no method but its constructor; preparation
  happens through attributes before construction.
- Spec V4.3.3 §12: no shared mutable state; §30: no duck typing.

## Decision

- None of them ships in 4.1.0. A DPO is a `final readonly class` with a
  constructor and needs no base class. Buses and aggregate roots return
  as typed components once they have a consumer and a design without
  naming conventions. There is no global helper; services come from the
  container the application holds.
- The test base is dropped: classes in `src` that extend PHPUnit would
  make PHPUnit a runtime dependency.

## Consequences

### Positive

- The kernel contains the kernel; every remaining type is covered by the
  suites and the conformance rules.

### Negative

- Applications that used the helpers or the base classes keep their own
  copies or wait for the components.

## Alternatives Considered

- **Keep them as they were:** they break §5.1, §12 and §30, and nothing in
  the tarball tested the buses or the aggregate root against a consumer.

## References

- Spec V4.3.3 §5.1, §7, §12, §30.
