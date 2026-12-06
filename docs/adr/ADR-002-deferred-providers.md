# ADR-002: Deferred Providers Belong to the Container

## Status

Superseded — V4.1.0, by kariricode/dependency-injection's
`DeferredProvider` (replaces the 4.0.1 tarball's ADR-002)

## Date

2026-12-06

## Context

The tarball's `DeferrableProvider` declared `provides()`; a
`ProviderManifest` mapped each id to its provider, and
`Application::make()` registered and booted the provider on first use. The
lookup lived in the application because the application wrapped the
container. kariricode/dependency-injection 4.0 now does the same inside
its container: a `DeferredProvider` (its `provides()`) registers and boots
when one of its ids is first resolved.

### Prior Art

- kariricode/dependency-injection 4.0, `Provider\DeferredProvider` and
  `Container::addProvider()`.
- Laravel's deferred providers, resolved by the container.

## Decision

- The kernel defines no deferred provider and keeps no manifest; every
  provider it is given registers and boots during `boot()`.
- An application that wants deferral adds those providers to its
  kariricode/dependency-injection container directly, with
  `addProvider()`, before or after booting the kernel.

## Consequences

### Positive

- One implementation of deferral, next to the bindings it defers.
- `boot()` does the same work every time; no first request pays for a
  provider's registration.

### Negative

- Deferral depends on the container chosen; another BindableContainer
  may not offer it.

## Alternatives Considered

- **Keep the manifest:** a second registry of ids beside the container's,
  and a `make()` the contract does not have.

## References

- kariricode/dependency-injection README, "Service Providers"; ADR-001.
