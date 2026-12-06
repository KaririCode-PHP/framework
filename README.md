# KaririCode Framework

[![CI](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml)
![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4)
![ARFA 1.3 level 1](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)
![License MIT](https://img.shields.io/badge/license-MIT-green)

The application kernel of the KaririCode Framework, for PHP 8.4. It boots
the service providers each KaririCode component ships, on the container
you choose, in two phases: every provider registers its bindings, then
every provider boots, with all of them in place; a provider that resolves
a service too early, or throws, stops the boot with a coded exception.
It reads the environment without guessing, and serves HTTP through a
PSR-15 middleware pipeline built once, at boot, that kariricode/runtime
runs on FrankenPHP, RoadRunner, Swoole or PHP-FPM. Spec V4.3.3, ARFA 1.3
level 1.

No KaririCode component is required: the kernel depends on
kariricode/contract, kariricode/exception and PSR-7/PSR-15, and finds
nothing by class name (ADR-003).

## 1. Features

- **Two-phase boot, enforced**: `register()` on every provider, then
  `boot()`; `get()` is refused while providers register, so the order of
  the list cannot matter (ADR-001).
- **Any container of the contract**: `KaririCode\Contract\DI\BindableContainer`,
  such as kariricode/dependency-injection's `Container`.
- **The components' own providers**: tenancy, runtime, circuit-breaker,
  rate-limiter, cache, console and the others implement
  `KaririCode\Contract\DI\ServiceProvider` (ADR-007).
- **Environment that fails closed**: APP_ENV unset means production; a
  value it does not know is refused, never turned into a debug
  environment (ADR-008).
- **HTTP kernel**: a PSR-15 handler; the pipeline is composed once and
  resolved from the container once; exceptions reach the runtime
  unchanged, so a 404 stays a 404 (ADR-006).
- **Coded exceptions**: block FW 9300–9399 on kariricode/exception
  (ADR-012).

## 2. Installation

```bash
composer require kariricode/framework
```

Then a container and the components you use, for example
`kariricode/dependency-injection`, `kariricode/runtime`,
`kariricode/http` and `kariricode/configurator` (for an
`EnvironmentResolver`). PHP 8.4 or later.

## 3. Quick Start

```php
// bootstrap/app.php
use KaririCode\Configurator\Environment\SystemEnvironmentResolver;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Http\HttpKernel;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Http\Middleware\CorsMiddleware;
use KaririCode\Runtime\Provider\RuntimeServiceProvider;
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Middleware\TenantMiddleware;
use KaririCode\Tenancy\Provider\TenancyServiceProvider;

$container = new Container();
$application = Application::create(
    basePath: dirname(__DIR__),
    environment: Environment::fromResolver(new SystemEnvironmentResolver()),
    container: $container,
    providers: [
        new TenancyServiceProvider(TenancyConfiguration::fromConfig(['resolvers' => ['header']])),
        new RuntimeServiceProvider(),
        new AppServiceProvider(),        // your routes, handlers and bindings
    ],
);
$application->boot();

return [$application, HttpKernel::fromContainer(
    container: $container,
    handler: RouterRequestHandler::class,
    middleware: [CorsMiddleware::class, TenantMiddleware::class],
)];
```

```php
// public/index.php
[$application, $kernel] = require dirname(__DIR__) . '/bootstrap/app.php';

$application->container->get(KaririCode\Runtime\Runtime::class)->run($kernel);
```

The application is built from the objects you give it. A provider listed
before another can still use its services in `boot()`: the tenancy
provider above reads the runtime's sandbox, bound by the provider after
it.

## 4. Providers

A provider binds in `register()` and resolves in `boot()` or later:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(RouterRequestHandler::class, static fn(): RouterRequestHandler => new RouterRequestHandler(
            (new RouteRegistry())->get('/status', 'status'),
            static fn(mixed $target): mixed => $container->get((string) $target),   // resolved per request, after the boot
        ), singleton: true);
        $container->bind('status', static fn(): Closure => static fn(): array => ['status' => 'ok']);
        $container->bind(CorsMiddleware::class, static fn(): CorsMiddleware => new CorsMiddleware(), singleton: true);
        // What the tenancy provider takes from the application (tenancy README §3, §10):
        $container->bind(ResponseFactoryInterface::class, static fn(): Psr17Factory => new Psr17Factory(), singleton: true);
        $container->bind(TenantLoader::class, static fn(): TenantLoader => new TenantStore($rows), singleton: true);
    }

    public function boot(): void {}
}
```

`$container->get()` inside `register()` throws `ProviderException` 9312,
whose previous exception is `ConfigurationException` 9311: the service
would be built from whichever bindings happened to exist. A factory, like
the resolver above, runs after the boot and may resolve anything. A
provider that throws stops the boot (9312 while registering, 9313 while
booting), with its exception as the previous one.

Deferred providers belong to the container: add them to
kariricode/dependency-injection with `addProvider()` (ADR-002).

## 5. Boot Report

```php
$report = $application->boot();

$report->environment;   // Environment::Production
$report->providers;     // [TenancyServiceProvider::class, RuntimeServiceProvider::class, AppServiceProvider::class]
$report->durationMs;    // 3.1
```

`boot()` binds the application, its `Environment` and the report in the
container under their classes. A container boots one application once:
a second `boot()`, or one after a failed boot, throws 9310.

## 6. Environment

```php
$environment = Environment::fromResolver(new SystemEnvironmentResolver());   // reads APP_ENV
$environment = Environment::fromResolver($dotenvResolver, 'KARIRICODE_ENV');

$environment->isDebug();   // true for local and testing only
```

| APP_ENV | Result |
|---|---|
| unset | `Environment::Production` |
| `local`, `testing`, `staging`, `production` (any case, spaces trimmed) | that environment |
| anything else (`prod`, `dev`, empty) | `ConfigurationException` 9303, naming the variable, not the value |

## 7. HTTP Kernel

```php
$kernel = new HttpKernel($router, [$cors, $tenant]);                        // objects
$kernel = HttpKernel::fromContainer(container: $container, handler: RouterRequestHandler::class, middleware: [CorsMiddleware::class]);

$response = $kernel->handle($request);   // CORS, then the router
```

Middleware runs outermost first. `fromContainer()` resolves every id when
the kernel is built and refuses a handler or middleware of the wrong kind
(9320, 9321) or one the container cannot build (9322), so a typo fails at
boot. Exceptions pass through unchanged; kariricode/runtime logs them and
answers with a generic 500, and an error middleware can map
kariricode/contract's families (NotFound to 404) first.

## 8. Paths

```php
$application->path();                 // the base path, canonical
$application->path('storage/cache');  // /srv/app/storage/cache
$application->path('../etc');         // ConfigurationException 9304
```

## 9. Errors

| Code | Exception | When |
|---|---|---|
| 9300 | ConfigurationException | the base path is not an absolute path to a readable directory |
| 9301, 9302 | ConfigurationException | a provider entry is not a provider, or a provider class is listed twice |
| 9303 | ConfigurationException | APP_ENV names no environment |
| 9304 | ConfigurationException | a path leaves the base path |
| 9310 | ConfigurationException | the container has booted an application already, or a boot on it failed |
| 9311 | ConfigurationException | a service was resolved while providers registered |
| 9312, 9313 | ProviderException | a provider threw while registering or booting |
| 9320–9322 | ConfigurationException | the kernel's handler or middleware is of the wrong kind or cannot be resolved |

Every exception implements `FrameworkException` and carries a
`FrameworkCode` in `$errorCode`; messages name variables, classes and
service ids, never rejected values, paths or nested messages.

## 10. Coming from the 4.0.1 tarball

The bridges, the framework's own providers, the bootstrapper chain, the
console kernel, `AbstractDpo`, the buses, `AggregateRoot`, the `app()`
helpers and `ApplicationTestCase` are withdrawn (ADR-007, ADR-009,
ADR-010, ADR-013); each component's own provider replaces the bridges.
`ServiceProvider` and `BindableContainer` now come from
`KaririCode\Contract\DI` (ADR-005). The CHANGELOG lists every change and
the defects each one fixes.

## 11. Security

See [SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §9 for the fail-closed cases.

## 12. Development

The quality gates run through KaririCode Devkit (`kcode` 1.3.1), with the
configs committed at the root; there is no QA tool in `require-dev`
(only nyholm/psr7, which the suites build messages with), no Docker and
no Makefile.

```bash
composer install     # the runtime and nyholm/psr7, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites, in memory |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded in [QD-V433](docs/quality/QD-V433-COMPLIANCE.md) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| End to end | booted with kariricode/dependency-injection and the tenancy, runtime and circuit-breaker providers, served over HTTP by kariricode/runtime (QD-V433 §2) |

[CONTRIBUTING.md](CONTRIBUTING.md) lists every gate; design decisions are
in [docs/adr](docs/adr), the specification in [docs/spec](docs/spec).

## 13. License

MIT — see [LICENSE](LICENSE).
