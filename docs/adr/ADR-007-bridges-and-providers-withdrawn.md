# ADR-007: The Integration Bridges and the Framework's Providers Are Withdrawn

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball carried twelve "bridges" (cache, events, logger, circuit
breaker, rate limiter, dataflow, template, observability, i18n, ORM,
runtime, tenancy) and eight providers of its own (core, event, logging,
cache, observability, queue, runtime, tenancy). Each guessed at another
package's API through `class_exists()`, `method_exists()` and
`property_exists()` and degraded to a no-op on any mismatch. Against the
real packages most guesses were wrong (ADR-003), so the bridges and
providers ran their fallbacks: no cache, no logs, no events, without a
word. Meanwhile every KaririCode component now ships its own
`ServiceProvider` on the contract: cache, circuit-breaker, rate-limiter,
runtime, tenancy, console, template, dataflow, observability, serializer,
sanitizer, normalizer, mapper, class-discovery, cli, async and queue.

### Prior Art

- kariricode/contract ADR-005: providers live with the components.
- The tenancy, runtime and circuit-breaker providers, booted on this
  kernel with kariricode/dependency-injection (QD-V433 §2).

## Decision

- 4.1.0 ships no bridge and no provider for another package. An
  application lists the components' own providers.
- What a bridge wrapped (a cache with `remember()`, a tracer, a tenant
  lookup) belongs to the component that owns the service.

## Consequences

### Positive

- The integration of each component is written and tested by that
  component, against its own API.
- Nothing degrades silently.

### Negative

- Applications written against the bridges move to the components'
  APIs.

## Alternatives Considered

- **Fix each bridge against the current API:** twelve duplicates of
  integrations the components already ship, coupled to their internals.

## References

- kariricode/contract ADR-005; ADR-003; Spec V4.3.3 §30 (no duck
  typing).

## Amendment — 6.1.0 (2026-12-18)

The providers stay with the components; the kernel finds them through
the metadata each package publishes (ADR-021). Adapters for the
components return from 6.2.0 in an `Integration` namespace under the
conditions this record lacked: each typed against a released package,
tested against it in CI, and kept out of other majors by `conflict`, with
no class probe and no fallback (ADR-003).
