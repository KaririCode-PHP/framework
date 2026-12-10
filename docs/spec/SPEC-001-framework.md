# SPEC-001: kariricode/framework 4.1.0

- **Status:** Accepted — 4.1.0
- **Date:** 2026-12-06
- **Standards:** KaririCode Spec V4.3.3; ARFA 1.3 level 1 (Core);
  OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

## 1. Purpose

The application kernel of the KaririCode ecosystem: the composition root
that boots the service providers each component ships, on a container
the application chooses, and the HTTP entry point that runs the
middleware pipeline in front of the application's request handler. It
replaces the 4.0.1 tarball, never released, whose bridges, providers,
patterns and kernels are withdrawn (§11, §12).

## 2. Components

| Type | Role |
|---|---|
| `Application\Application` | `create()` checks the base path and the providers; `boot()` runs every `register()`, then every `boot()`; `path()` |
| `Application\RegistrationContainer` (internal) | the container as providers see it while registering: `get()` refused |
| `Application\BootReport` | the environment, the providers in order, the duration |
| `Enum\Environment` | local, testing, staging, production; `fromResolver()`, `isDebug()` |
| `Http\HttpKernel` | PSR-15 handler: the middleware pipeline, built once, in front of a request handler; `fromContainer()` |
| `Http\MiddlewareHandler` (internal) | one layer of the pipeline |
| `Exception\*` | `FrameworkException` marker, `ConfigurationException`, `ProviderException`, `FrameworkCode` |

The package depends on kariricode/contract (`DI\ServiceProvider`,
`DI\BindableContainer`, `Environment\EnvironmentResolver`, the exception
families), kariricode/exception and PSR-7 and PSR-15. No KaririCode
component is required (ADR-003).

## 3. Application

### 3.1 Creation

`Application::create(basePath, environment, container, providers)`:

| Argument | Rule | Failure |
|---|---|---|
| `basePath` | absolute path (`/`, a drive with a separator, or a UNC prefix) to a readable directory, no NUL byte; kept as `realpath()` | 9300 |
| `environment` | an `Environment` | — |
| `container` | any `KaririCode\Contract\DI\BindableContainer` | — |
| `providers` | every entry a `ServiceProvider`, each class once; keys dropped, order kept | 9301, 9302 |

### 3.2 Boot

1. A container that has `Application::class` bound has booted (or failed
   to boot) an application: 9310.
2. Bind the application and its `Environment` under their classes.
3. Register: for each provider in order, `register()` through a
   `RegistrationContainer`; `get()` throws 9311 there; any exception
   stops the boot as 9312 with the exception as the previous one.
4. Close the registration window.
5. Boot: for each provider in order, `boot()`; any exception stops the
   boot as 9313 with the exception as the previous one.
6. Bind and return the `BootReport`.

### 3.3 Paths

`path('')` is the base path; `path($relative)` joins a relative path
without a `..` segment, a leading separator, a drive or a NUL byte (9304).

## 4. Environment

`Environment::fromResolver($resolver, 'APP_ENV')`: unset means
`production`; the value, trimmed and lower-cased, must be `local`,
`testing`, `staging` or `production` (9303, naming the variable only).
`isDebug()` is true for `local` and `testing` (ADR-008).

## 5. HTTP Kernel

| Operation | Behaviour |
|---|---|
| `new HttpKernel($handler, $middleware)` | entries must be `MiddlewareInterface` (9321, by position); keys dropped; layers composed outermost first |
| `HttpKernel::fromContainer($container, $handler, $middleware)` | each id resolved once: a failure is 9322 (previous kept); a handler that is no `RequestHandlerInterface` is 9320; a middleware that is no `MiddlewareInterface` is 9321 |
| `handle($request)` | runs the pipeline; exceptions reach the caller unchanged |

The kernel installs no error handler; kariricode/runtime serves it and
answers exceptions (ADR-006).

## 6. Error Codes: FW 9300–9399

| Code | Case | Exception (family) |
|---|---|---|
| 9300 | InvalidBasePath | ConfigurationException (Configuration) |
| 9301 | NotAProvider | ConfigurationException (Configuration) |
| 9302 | DuplicateProvider | ConfigurationException (Configuration) |
| 9303 | InvalidEnvironment | ConfigurationException (Configuration) |
| 9304 | InvalidPath | ConfigurationException (Configuration) |
| 9310 | AlreadyBooted | ConfigurationException (Configuration) |
| 9311 | ResolvedWhileRegistering | ConfigurationException (Configuration) |
| 9312 | RegistrationFailed | ProviderException (ContainerFailure) |
| 9313 | BootFailed | ProviderException (ContainerFailure) |
| 9320 | NotARequestHandler | ConfigurationException (Configuration) |
| 9321 | NotAMiddleware | ConfigurationException (Configuration) |
| 9322 | ServiceUnresolvable | ConfigurationException (Configuration) |
| 9330–9399 | not used | — |

Messages start with `[FW_NNNN]` and name variables, classes and service
ids, quoted; never a rejected value, a path or another exception's
message (Spec V4.3.3 E-047, ADR-012).

## 7. ARFA 1.3

| Principle | In this package |
|---|---|
| P1 Immutable state | `Application`, `HttpKernel`, `MiddlewareHandler` and `BootReport` are `final readonly`; the only mutable state is the registration window's flag |
| P4 Protocol agnosticism | the application knows no protocol; HTTP lives in `Http\` |
| P5 Continuous observability | `BootReport`: environment, providers, duration |

Level 1, Core (ARFA 1.3 §6.2): synchronous execution on any PHP 8.4
runtime, with no event loop and no extension. Level 2, Reactive (§6.3),
adds futures, a non-blocking event loop and non-blocking I/O. Persistent
workers belong to level 3, Full (§6.4), which also requires level 2;
worker mode is kariricode/runtime's.

## 8. Ecosystem

| Package | Relation |
|---|---|
| kariricode/contract ^2.12 | required: DI, environment and exception contracts |
| kariricode/exception ^2.0.3 | required: exception bases, CODE-BLOCKS.md |
| psr/http-message, psr/http-server-handler, psr/http-server-middleware | required: the HTTP kernel |
| kariricode/dependency-injection | suggested: the container |
| kariricode/runtime | suggested: serves the kernel |
| kariricode/http | suggested: `RouterRequestHandler`, middleware |
| kariricode/dotenv, kariricode/configurator | suggested: `EnvironmentResolver` implementations |

## 9. Security

### 9.1 Fail closed

| Case | Behaviour |
|---|---|
| Unknown APP_ENV value | 9303 at boot, never a debug environment |
| Unset APP_ENV | production (no debug) |
| Provider that is not one, or listed twice | 9301, 9302 at creation |
| Service resolved while providers register | 9311, the boot stops |
| Provider that throws | 9312 or 9313, the boot stops, no later provider runs |
| Second boot, or a boot after a failed one, on a container | 9310 |
| Kernel service missing or of the wrong kind | 9320–9322 when the kernel is built |
| Path with `..`, absolute, or with a NUL byte | 9304 |
| Exception in the pipeline | reaches the caller unchanged, family intact |

The suites' `fail-closed` group holds these cases.

### 9.2 Information

Messages carry no rejected value, path or nested message (E-047). The
kernel installs no handler that prints errors; the runtime answers them
with a generic body.

### 9.3 OWASP ASVS 5.0, level 2

| Control | Requirement |
|---|---|
| Debug off unless the environment is local or testing; unknown values refused | V13.4.2 |
| Errors handled without fail-open fallbacks; boot stops on any provider failure | V16.5.3 |
| No values in messages | V16.2.5 |
| No global or static mutable state | V15.4 |

## 10. Quality Gates

Spec V4.3.3 §29.1 through kcode 1.3.1 (ADR-011); the record is
`docs/quality/QD-V433-COMPLIANCE.md`.

## 11. Known Limitations

| # | Limitation | Until |
|---|---|---|
| L-1 | No deferred providers in the kernel; kariricode/dependency-injection defers them itself | — (by design, ADR-002) |
| L-2 | No console or queue kernel | kariricode/queue is released (ADR-010) |
| L-3 | No attribute discovery | built on kariricode/class-discovery (ADR-004) |
| L-4 | No container in the package; kariricode/dependency-injection is not on Packagist yet | its release |
| L-5 | `BootReport::$durationMs` is wall-clock time (`microtime(true)`) | — |

## 12. Errata

### 12.1 4.1.0 against the 4.0.1 tarball (2026-12-06)

Each was reproduced on the tarball's own classes with the real packages
installed before it was written down (QD-V433 §2).

| # | Tarball | 4.1.0 |
|---|---|---|
| F-01 | `class_exists()` probes for classes the packages do not have: with kariricode/cache installed, a no-op cache (`set()` false); with kariricode/logging, a `NullLogger`; with kariricode/event-dispatcher, a dispatcher that drops events | no probing; components' own providers (ADR-003, ADR-007) |
| F-02 | `DependencyInjection\Container` probed instead of `Core\Container`: the tarball's stub container ran with DI installed | the application passes its container |
| F-03 | APP_ENV `prod` or empty became `local`, debug on | 9303; unset means production (ADR-008) |
| F-04 | A misspelt provider in `config/app.php` skipped without a word; configuration errors swallowed | provider instances; 9301, 9302 (ADR-013) |
| F-05 | `register()` could resolve services despite ADR-001 | 9311 (ADR-001) |
| F-06 | Every pipeline exception wrapped in 9023 with the original message: NotFound became a generic failure | exceptions unchanged (ADR-006) |
| F-07 | Middleware resolved from the container on every request | resolved once, at boot |
| F-08 | A failing middleware factory lost its cause (9020 without previous) | 9322 keeps the previous exception |
| F-09 | `ConsoleKernel` looked for `Console\Application`; with kariricode/console bound under `Core\Application` it threw | withdrawn (ADR-010) |
| F-10 | Codes 9000–9099 collide with console 4.6.0 (9001–9007) | FW 9300–9399 (ADR-012) |
| F-11 | Static process singleton for `app()`; `method_exists()` throughout | none (ADR-009) |
| F-12 | `AbstractDpo` with methods, against §5.1 | withdrawn (ADR-009) |

## 13. References

- KaririCode Spec V4.3.3 (§5.1, §8.3, §8.4, §12, §18, §29–§32, E-047);
  ARFA 1.3.
- kariricode/contract ADR-005; kariricode/runtime ADR-004.
- PHP-FIG PSR-7, PSR-15; OWASP ASVS 5.0; Mark Seemann, "Composition
  Root" (2011).
