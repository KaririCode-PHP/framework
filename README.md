# KaririCode Framework

[![CI](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/framework)](https://packagist.org/packages/kariricode/framework)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)

The application kernel: boots the service providers in two phases and serves HTTP through a PSR-15 pipeline.

The application kernel of the KaririCode Framework, for PHP 8.4. It boots the
service providers each KaririCode component ships, on the container you choose,
in two phases: every provider registers its bindings, then every provider boots,
with all of them in place; a provider that resolves a service too early, or
throws, stops the boot with a coded exception. It reads the environment without
guessing, and serves HTTP through a PSR-15 middleware pipeline built once, at
boot, that kariricode/runtime runs on FrankenPHP, RoadRunner, Swoole or PHP-FPM.

No KaririCode component is required: the kernel depends on
kariricode/contract, kariricode/exception and PSR-7/PSR-15, and finds
nothing by class name (ADR-003).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Providers](#providers)
- [Boot report](#boot-report)
- [Environment](#environment)
- [HTTP kernel](#http-kernel)
- [Paths](#paths)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Upgrading](#upgrading)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Features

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

## Requirements

- PHP ^8.4
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.12
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.0.3
- [psr/http-message](https://packagist.org/packages/psr/http-message) ^2.0
- [psr/http-server-handler](https://packagist.org/packages/psr/http-server-handler)
  ^1.0
- [psr/http-server-middleware](https://packagist.org/packages/psr/http-server-middleware)
  ^1.0

## Installation

```bash
composer require kariricode/framework
```

Then a container and the components you use, for example
`kariricode/dependency-injection`, `kariricode/runtime`,
`kariricode/http` and `kariricode/configurator` (for an
`EnvironmentResolver`). PHP 8.4 or later.

## Usage

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Http\HttpKernel;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StatusHandler implements RequestHandlerInterface
{
    public function __construct(private readonly Environment $environment) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['environment' => $this->environment->value], JSON_THROW_ON_ERROR));
    }
}

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(StatusHandler::class, static fn (BindableContainer $services): StatusHandler
            => new StatusHandler($services->get(Environment::class)), singleton: true);
    }

    public function boot(): void {}
}

$container = new Container();
$application = Application::create(
    basePath: __DIR__,
    environment: Environment::Production,
    container: $container,
    providers: [new AppServiceProvider()],
);
$application->boot();

$kernel = HttpKernel::fromContainer(container: $container, handler: StatusHandler::class);
$response = $kernel->handle(new ServerRequest('GET', '/status'));

assert((string) $response->getBody() === '{"environment":"production"}');
```

That is the whole shape of an application: a container, the providers, the
boot, and the HTTP kernel built from the container. It runs with
`composer require kariricode/framework kariricode/dependency-injection nyholm/psr7`.
The [tutorial](docs/tutorials/first-application.md) builds it step by step and
serves it; [Serve the application with kariricode/runtime](docs/how-to/serve-with-kariricode-runtime.md)
shows a production composition root, with the router of kariricode/http, the
tenancy component and kariricode/runtime on FrankenPHP, RoadRunner, Swoole or
PHP-FPM.

## Providers

A provider binds in `register()` and resolves in `boot()` or later:

```php
// illustrative: uses kariricode/http and kariricode/tenancy, which this package does not install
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
        // What the tenancy provider takes from the application (see the tenancy README):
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

## Boot report

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Application\Application;
use KaririCode\Framework\Application\BootReport;
use KaririCode\Framework\Enum\Environment;

$container = new Container();
$report = Application::create(basePath: __DIR__, environment: Environment::Production, container: $container)->boot();

assert($report->environment === Environment::Production);
assert($report->providers === []);      // the provider classes, in boot order
assert($report->durationMs > 0.0);
assert($container->get(BootReport::class) === $report);
```

`boot()` binds the application, its `Environment` and the report in the
container under their classes. A container boots one application once:
a second `boot()`, or one after a failed boot, throws 9310.

## Environment

```php
// illustrative: SystemEnvironmentResolver comes from kariricode/configurator
$environment = Environment::fromResolver(new SystemEnvironmentResolver());   // reads APP_ENV
$environment = Environment::fromResolver($dotenvResolver, 'KARIRICODE_ENV');

$environment->isDebug();   // true for local and testing only
```

| APP_ENV | Result |
|---|---|
| unset | `Environment::Production` |
| `local`, `testing`, `staging`, `production` (any case, spaces trimmed) | that environment |
| anything else (`prod`, `dev`, empty) | `ConfigurationException` 9303, naming the variable, not the value |

## HTTP kernel

```php
// illustrative: $router, $cors and $tenant are a request handler and two middleware built elsewhere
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

## Paths

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ConfigurationException;

$application = Application::create(basePath: __DIR__, environment: Environment::Production, container: new Container());
$base = realpath(__DIR__);

assert($application->path() === $base);                                                  // the base path, canonical
assert($application->path('storage/cache') === $base . DIRECTORY_SEPARATOR . 'storage/cache');

try {
    $application->path('../etc');
    assert(false, 'a path may not leave the base path');
} catch (ConfigurationException $exception) {
    assert($exception->getCode() === 9304);
}
```

## Limits

- Attribute discovery of providers is not implemented: providers are listed in code ([ADR-004](docs/adr/ADR-004-attribute-discovery.md), deferred).
- Middleware cannot be added after the HTTP kernel is built; build another kernel instead ([ADR-006](docs/adr/ADR-006-http-kernel.md)).
- A boot that failed cannot be retried on the same container (9310): build a new application ([ADR-001](docs/adr/ADR-001-two-phase-boot.md)).
- The console and queue kernels need their packages installed; no kernel probes for a package it does not depend on ([ADR-010](docs/adr/ADR-010-console-and-queue-kernels.md)).
- The kernel never reads `getenv()` or `$_ENV`: the environment comes from an `EnvironmentResolver` you bind ([choose the environment](docs/how-to/choose-the-environment.md)).

## Errors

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

## Conformance

This revision declares KaririCode Specification 4.6.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | V4.3.3 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | FW 9300–9399 |

The quality gates and their latest results:
[QD-V433-COMPLIANCE](docs/quality/QD-V433-COMPLIANCE.md).

## Compatibility

The 8 public types tagged `@api` are covered: within 4.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.6 §32.3). The 2 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

The bridges, the framework's own providers, the bootstrapper chain, the
console kernel, `AbstractDpo`, the buses, `AggregateRoot`, the `app()`
helpers and `ApplicationTestCase` are withdrawn (ADR-007, ADR-009,
ADR-010, ADR-013); each component's own provider replaces the bridges.
`ServiceProvider` and `BindableContainer` now come from
`KaririCode\Contract\DI` (ADR-005). The CHANGELOG lists every change and
the defects each one fixes.

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.3.1), with the
configs committed at the root; there is no QA tool in `require-dev` (only
nyholm/psr7, which the suites build messages with, and
kariricode/dependency-injection, the container the guides' examples boot,
ADR-014), no Docker and no Makefile.

```bash
composer install     # the runtime and the development packages, from composer.lock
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

## Documentation

- [Tutorial: build your first application](docs/tutorials/first-application.md):
  a provider, the boot, a middleware and a server, step by step
- [How-to guides](docs/README.md#guides): providers, the environment, the
  HTTP pipeline, tests, production with kariricode/runtime
- [Why the boot has two phases](docs/explanation/two-phase-boot.md),
  [why mistakes stop the boot](docs/explanation/fail-at-boot.md) and
  [what the kernel leaves to the components](docs/explanation/what-the-kernel-leaves-out.md)
- [SPEC-001: kariricode/framework 4.1.0](docs/spec/SPEC-001-framework.md)
- [Architecture decision records](docs/adr) (14)
- [QD-V433-COMPLIANCE: kariricode/framework 4.1.0](docs/quality/QD-V433-COMPLIANCE.md)

## Security

See [SECURITY.md](SECURITY.md) for the threat model and the ASVS 5.0
mapping, and SPEC-001 §9 for the fail-closed cases.

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/framework/issues); pull
requests must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE) © KaririCode Framework
