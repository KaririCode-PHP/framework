# ADR-008: The Environment Fails Closed

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball read `APP_ENV` with `Environment::fromEnv()`, which returned
`local`, a debug environment, for any value it did not know: `prod`, an
empty value or a misspelling all ran with debug on. An unset variable also
meant `local`.

### Prior Art

- OWASP ASVS 5.0 V13.4.2 (level 2): debug modes are disabled in
  production environments.
- Laravel's `env('APP_ENV', 'production')`: an unset variable means
  production.
- The Twelve-Factor App, "III. Config".

## Decision

- `Environment::fromResolver()` reads the variable (APP_ENV by default)
  through kariricode/contract's `EnvironmentResolver`, trims and
  lower-cases it, and accepts `local`, `testing`, `staging` and
  `production`.
- An unset variable means `production`. Any other value throws
  ConfigurationException 9303, which names the variable, not the value.
- `isDebug()` is true for `local` and `testing` only.

## Consequences

### Positive

- A typo stops the application at boot instead of turning debug output
  on in production.

### Negative

- Applications that used other names (`dev`, `prod`) rename them.

## Alternatives Considered

- **Fall back to production on an unknown value:** safe, but hides the
  typo; the operator meant something and should be told.
- **Require the variable:** strict, but every library and tool that runs
  without it would have to set it.

## References

- OWASP ASVS 5.0 V13.4.2; Spec V4.3.3 §8.3 (fail closed), §20, E-047.
