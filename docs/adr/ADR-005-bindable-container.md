# ADR-005: BindableContainer

## Status

Superseded — V4.1.0, by kariricode/contract's `DI\BindableContainer`
(replaces the 4.0.1 tarball's ADR-005)

## Date

2026-12-06

## Context

The tarball introduced `KaririCode\Framework\Contract\BindableContainer`
(PSR-11 plus `bind()` and `instance()`) and its own `ServiceProvider`,
because PSR-11 has no registration methods. kariricode/contract 2.11
moved both, with the same names and signatures, into `KaririCode\Contract\DI`
(its ADR-005), so that components implement providers without depending
on the framework.

### Prior Art

- kariricode/contract ADR-005, "Service providers".

## Decision

- The kernel uses `KaririCode\Contract\DI\BindableContainer` and
  `ServiceProvider` and declares no contract of its own; the conformance
  suite checks that the only interface in the sources is the exception
  marker.

## Consequences

### Positive

- One definition; the providers of tenancy, runtime, circuit-breaker,
  rate-limiter, cache and the others boot on the kernel unchanged.

### Negative

- Applications written against the tarball's namespace change their
  imports (`KaririCode\Framework\Contract` to `KaririCode\Contract\DI`).

## Alternatives Considered

- **Keep an alias in the framework:** two names for one contract, and a
  dependency on the framework for components that must not have one.

## References

- kariricode/contract ADR-005; ADR-003.
