# ADR-013: The Bootstrapper Chain Is Withdrawn

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball booted through a chain of bootstrappers: `LoadEnvironment`
(kariricode/dotenv through `class_exists()`), `LoadConfiguration` (every
`config/*.php` into a `config` binding, and the container chosen by class
name), `RegisterProviders` (provider classes from `config/app.php`),
`BootProviders` and `SetupExceptionHandling` (global error and exception
handlers). Run against the real packages, a misspelt provider class in
`config/app.php` was skipped without a word (`class_exists()` false), and
any error while reading the configuration was swallowed.

### Prior Art

- The component providers take their configuration as constructor values
  (`TenancyConfiguration::fromConfig()`, the cache registry factory), not
  from a `config` binding.
- kariricode/runtime installs the error handling of each driver.

## Decision

- `Application::create()` takes what the chain looked up: the base path,
  the Environment (from `Environment::fromResolver()`), the container and
  the provider instances. `boot()` replaces the chain.
- The kernel loads no configuration files; each provider receives its
  configuration when the entry script builds it, through
  kariricode/configurator or plain arrays.
- The kernel installs no global handler (ADR-006).

## Consequences

### Positive

- A provider is an object the entry script built: a misspelt class fails
  at once, with PHP's own error.
- No global state is changed by booting.

### Negative

- The entry script builds the providers with their configuration.

## Alternatives Considered

- **Keep `config/app.php` with class names:** a string list checked only
  at run time, and the place where the tarball dropped a provider
  silently.

## References

- ADR-001; ADR-003; ADR-006; kariricode/configurator README.
