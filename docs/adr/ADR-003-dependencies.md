# ADR-003: Dependencies Through kariricode/contract, Nothing Looked Up by Name

## Status

Accepted — V4.1.0 (rewrites the 4.0.1 tarball's ADR-003). Amended by
ADR-015 in V4.2.0: `require` adds psr/clock, the PSR-20 interface the
ARFA core reads time from. Amended by ADR-016 in V4.4.0: `require` adds
psr/http-factory, the PSR-17 interfaces `ProblemDetailsMiddleware` builds
its responses with.

## Date

2026-12-06

## Context

The tarball required only PSR interfaces and reached every KaririCode
package through `class_exists()` and `method_exists()`, falling back to a
no-op stub when a class was absent ("fail-open"). Run against the real
packages (2026-12-06), the class names it probed did not exist:
`KaririCode\Cache\CacheManager`, `Logging\LoggerFactory`,
`EventDispatcher\EventDispatcher`, `DependencyInjection\Container`,
`Console\Application`. With kariricode/cache installed, its cache service
was the no-op stub (`set()` false, `get()` the default); with
kariricode/logging, a `NullLogger`; with kariricode/event-dispatcher, a
dispatcher that drops every event; with kariricode/dependency-injection,
its own minimal container. Nothing reported the substitution.

### Prior Art

- Spec V4.3.3 §31: coupling between components goes through
  kariricode/contract; §8.3 and the antipattern list of §18: a `catch`
  or a fallback that fails open is an A10:2025 defect.
- kariricode/contract ADR-005: `DI\ServiceProvider` and
  `DI\BindableContainer` moved there from the framework, so components
  stop depending on it.

## Decision

- `require`: PHP 8.4, kariricode/contract ^2.12, kariricode/exception
  ^2.0.2, psr/http-message, psr/http-server-handler and
  psr/http-server-middleware. No KaririCode component is required;
  dependency-injection, runtime, http, dotenv and configurator are
  suggested.
- The kernel types against the contract (`ServiceProvider`,
  `BindableContainer`, `EnvironmentResolver`) and against PSR-15. It
  receives objects; it never probes for a class, a method or a property,
  and never substitutes a stub. The conformance suite forbids
  `class_exists()`, `method_exists()` and their kin in the sources.

## Consequences

### Positive

- A misconfigured application fails at boot with a code instead of
  running without its cache, its logs or its events.
- Components and the kernel depend on the same contract package; none
  depends on the other.

### Negative

- The application chooses and installs a container
  (kariricode/dependency-injection, typically) and the components it
  uses; the kernel brings none.

## Alternatives Considered

- **Require every component:** the framework would pull the whole
  ecosystem and create cycles with the components that integrate with it.
- **Probe with the right class names:** still silent when a name changes
  again, and still a guess at each package's API.

## References

- Spec V4.3.3 §30, §31; kariricode/contract ADR-005; ADR-007.
