# ADR-001: Two-Phase Boot, Enforced

## Status

Accepted — V4.1.0 (rewrites the 4.0.1 tarball's ADR-001)

## Date

2026-12-06

## Context

The 4.0.1 tarball described a two-phase bootstrap (every provider's
`register()`, then every provider's `boot()`) and said that resolving a
service inside `register()` was forbidden, but nothing enforced it: each
provider received the container itself. Its `Application` kept the phase,
the loaded providers, a boot-cycle guard and the container in mutable
properties, plus a process-wide static singleton for the `app()` helper,
and its bootstrappers reached into it through `method_exists()`.

### Prior Art

- kariricode/contract ADR-005 and `DI\BindableContainer`: "bind while
  providers register; resolve during boot() or later".
- kariricode/dependency-injection 4.0: `Container::addProvider()` and
  `boot()` run the same two phases for one container.
- Laravel's service providers (`register()`, then `boot()`); Mark
  Seemann, "Composition Root" (2011).

## Decision

- `Application::boot()` runs `register()` on every provider in list
  order, then `boot()` on every provider in the same order.
- Providers register through a `RegistrationContainer`: `bind()`,
  `instance()` and `has()` reach the container; `get()` throws
  ConfigurationException 9311 until every provider has registered. The
  window closes before the first `boot()`, so factories that captured it
  resolve normally afterwards.
- A provider that throws stops the boot with ProviderException (9312
  while registering, 9313 while booting); its exception is the previous
  one, and no later provider runs.
- The application is `final readonly`. The container carries the boot:
  `boot()` binds the application under its class first and refuses a
  container that already has it (9310), so a container boots once, and a
  failed boot cannot be retried on a half-configured container.
- `boot()` binds the Environment and returns a BootReport, also bound.

## Consequences

### Positive

- The order of the provider list cannot change what a provider sees:
  the guard turns an order dependency into an error at boot.
- No mutable state in the application; the one flag lives in the
  registration window and is closed by `boot()`.

### Negative

- A provider that resolved a service in `register()` must move that to
  `boot()` or into a factory. None of the providers run end to end
  (tenancy, runtime, circuit-breaker) needed to.

## Alternatives Considered

- **Document the rule only (the tarball):** the rule is broken silently
  and the failure appears as a missing binding, far from its cause.
- **Hand providers to the container's own `addProvider()`:** a method of
  kariricode/dependency-injection, not of the contract; the kernel would
  depend on one container.

## References

- kariricode/contract ADR-005 and `DI\ServiceProvider`,
  `DI\BindableContainer`; Spec V4.3.3 §12; Mark Seemann, "Composition
  Root" (2011).
