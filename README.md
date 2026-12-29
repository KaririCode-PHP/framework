# KaririCode Framework

[![CI](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/framework/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/framework)](https://packagist.org/packages/kariricode/framework)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

The kernel of the KaririCode Framework: runs the ARFA 1.3 Core, keeps business logic independent of the protocol (HTTP, gRPC, GraphQL, WebSocket, SSE, CLI) and boots the providers of the ecosystem's components in two phases.

The kernel of the KaririCode Framework, for PHP 8.4, and the reference
implementation of the Core of ARFA 1.3, the Adaptive Reactive Flow
Architecture: immutable payload states with a hash-chained history,
composable pipelines with error strategies, run synchronously or on the
promises of an event loop, the Data Preparation Object gateway and
adaptive rules per run. Business logic written as a flow does
not depend on the protocol it is served over (ARFA Principle 4). HTTP has
its edge here: a PSR-15 pipeline built once, at boot (`HttpKernel`,
`FlowHandler`), that kariricode/runtime serves on FrankenPHP, RoadRunner,
Swoole or PHP-FPM. gRPC, GraphQL, WebSocket, SSE and the console are
components of the ecosystem, each with its own provider.

The kernel boots those providers on the container you choose, in two
phases: every provider registers its bindings, then every provider boots,
with all of them in place; a provider that resolves a service too early, or
throws, stops the boot with a coded exception. It reads the environment
without guessing.

No KaririCode component is required: the kernel depends on
kariricode/contract, kariricode/exception, PSR-7/PSR-15 and the PSR-20
clock, and finds nothing by class name (ADR-003).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Providers](#providers)
- [Package discovery](#package-discovery)
- [Boot report](#boot-report)
- [Environment](#environment)
- [HTTP kernel](#http-kernel)
- [ARFA core](#arfa-core)
- [Integration](#integration)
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

- **The ARFA 1.3 Core** (ADR-015, ADR-016): `PayloadState` with
  versions, retention, a SHA-256 hash chain, timestamps from a PSR-20
  clock and history snapshots sealed by the application's own
  encryption (ARFA 1.3 §12.5); `StatePipeline` with
  FailFast, Accumulate and Custom strategies and per-run metrics; the
  `Preparation` gateway that builds a DPO only from validated input, from
  closures or through the contract's `Sanitizer`, `Validator` and
  `Transformer` ports that kariricode/sanitizer, validator and transformer
  implement (ADR-021);
  `AdaptiveControl` with operator-written threshold rules; `Flow`,
  which runs them in ARFA's order; and `FlowHandler`, which serves a flow
  as a PSR-15 handler, from the decoded request to the encoded response.
- **The same pipeline on promises** (ADR-018): `AsyncPipeline`,
  `Flow::runAsync()` and `FlowEdge::handleAsync()` run ARFA's Algorithm 2
  on kariricode/contract's promise port, under the same strategies and
  measurements, on the event loop the application brings (kariricode/async
  binds the port); the kernel requires no loop.
- **Protocol independence** (ARFA 1.3, Principle 4): a flow takes decoded
  input and returns a result, whatever the transport. `FlowHandler` serves it
  over HTTP and `FlowEdge` behind any other native request, a command line,
  a gRPC call or a GraphQL operation, routed by the normalizers of
  kariricode/grpc, graphql, websocket, sse and console; both export each run
  through `observe` (ADR-016), and the runs that throw through
  `observeFailure` (ADR-024).
- **The console, the queue, observability and the protocols, adapted**
  (ADR-022, ADR-023): `FlowCommand` serves a flow as a kariricode/console
  command, `FlowJobHandler` as the handler of a kariricode/queue job, which
  goes to the dead-letter queue at once when the flow rejects its input,
  `FlowService` as the methods of a kariricode/grpc service,
  `FlowResolver` as a kariricode/graphql resolver and `FlowMessageHandler`
  as a kariricode/websocket handler; `FlowTelemetry` and `BootTelemetry`
  export runs and boots through kariricode/observability. Each loads only
  where its package is installed.
- **One rejection on every protocol** (ADR-023): `FlowResult` is
  kariricode/contract's `ValidationResult`, so `Failure::invalid($result)`
  is the failure kariricode/http, grpc, websocket and sse encode, with
  every field error.
- **Two-phase boot, enforced**: `register()` on every provider, then
  `boot()`; `get()` is refused while providers register, so the order of
  the list cannot matter (ADR-001).
- **Any container of the contract**: `KaririCode\Contract\DI\BindableContainer`,
  such as kariricode/dependency-injection's `Container`.
- **The components' own providers, discovered**: tenancy, runtime,
  error-handling, circuit-breaker, rate-limiter, cache, console and the
  others implement `KaririCode\Contract\DI\ServiceProvider` (ADR-007);
  `PackageManifest` reads the ones each installed package declares in its
  composer.json, in dependency order, and fails closed on one it cannot
  build (ADR-021).
- **One order for every middleware**: `MiddlewareStack` puts the
  middleware of each package in its `MiddlewareSlot`, from the request id
  to the application's own, whoever lists them (ADR-021).
- **One clock**: the boot binds a PSR-20 `ClockInterface` unless the
  container holds one, so every provider shares it and a test freezes
  them all (ADR-021).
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
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.16
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0 (required; Exception 2.x is not supported)
- [psr/clock](https://packagist.org/packages/psr/clock) ^1.0, the clock of
  the ARFA core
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
`kariricode/dependency-injection` ^5.4.1, `kariricode/runtime`,
`kariricode/http`, `kariricode/configurator` (for an
`EnvironmentResolver`) and `kariricode/error-handling` (the process-level
net the runtime installs), and `kariricode/console`, `kariricode/queue` ^6.4,
`kariricode/observability`, `kariricode/grpc`, `kariricode/graphql` or
`kariricode/websocket` 6 for the adapters of [Integration](#integration).
PHP 8.4 or later.

## Usage

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StatusHandler implements RequestHandlerInterface
{
    public function __construct(private readonly Environment $environment) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode(['environment' => $this->environment->value], JSON_THROW_ON_ERROR)));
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
`composer require kariricode/framework kariricode/dependency-injection:^5.4.1 kariricode/http`.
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

`$container->get()` inside `register()` throws `RegistrationFailedException`
9312, whose previous exception is `ResolvedWhileRegisteringException` 9311: the service
would be built from whichever bindings happened to exist. A factory, like
the resolver above, runs after the boot and may resolve anything. A
provider that throws stops the boot (9312 while registering, 9313 while
booting), with its exception as the previous one.

Deferred providers belong to the container: add them to
kariricode/dependency-injection with `addProvider()` (ADR-002).

## Package discovery

A package declares its providers in its composer.json, and an
application declares its own the same way:

```json
{
    "extra": {
        "kariricode": {
            "providers": ["KaririCode\\Tenancy\\Provider\\TenancyServiceProvider"],
            "dont-discover": ["kariricode/queue"]
        }
    }
}
```

`PackageManifest` reads them from Composer's installed.json and the
application's composer.json: a package's providers come after those of the
packages it requires, the application's last; `dont-discover` keeps the
packages it names out, or every package with `"*"`.

```php
// illustrative: CacheServiceProvider is kariricode/cache's, which needs its registry
$manifest = PackageManifest::cached(__DIR__, __DIR__ . '/var/cache/packages.json');
$providers = $manifest->providers(new CacheServiceProvider(registry: $registry));   // the configured instance takes its class's place
$report = Application::create(__DIR__, $environment, new Container(), $providers)->boot();
```

`providers()` builds each declared class with no argument. A provider
that needs its configuration is built by the application and passed in,
where it replaces the declared class; one nobody passes stops the boot
with 9306, like a class that does not exist or is no `ServiceProvider`.
`cached()` reads the manifest from a JSON file while the size and
modification time of both Composer files stay the same, and writes it
again when they change: the first request after `composer install` builds
it, or a deploy step does. A file the process cannot write is 9307.

## Boot report

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Application\BootReport;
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

Middleware runs outermost first. A `MiddlewareStack` orders the
middleware of several packages by `MiddlewareSlot`, whatever order they
are added in, and refuses one listed twice (9323):

```php
// illustrative: the middleware of kariricode/observability, http, rate-limiter, authenticator and tenancy
$stack = MiddlewareStack::empty()
    ->with(MiddlewareSlot::Tenancy, TenantMiddleware::class)
    ->with(MiddlewareSlot::Authentication, HttpAuthenticationMiddleware::class)
    ->with(MiddlewareSlot::Throttle, RateLimitMiddleware::class)
    ->with(MiddlewareSlot::ErrorBoundary, ProblemDetailsMiddleware::class)
    ->with(MiddlewareSlot::Cors, CorsMiddleware::class)
    ->with(MiddlewareSlot::Correlation, RequestIdMiddleware::class);
$kernel = HttpKernel::fromContainer(container: $container, handler: RouterRequestHandler::class, middleware: $stack);
// RequestId, CORS, problem details, rate limit, authentication, tenant, then the router
```

| Slot | Holds | Why there |
|---|---|---|
| `Correlation` | kariricode/observability `RequestIdMiddleware` | every log line, span and error carries the id |
| `Tracing`, `Metrics` | observability `TracingMiddleware`, `MetricsMiddleware` | they see the final status of everything inside |
| `Cors` | kariricode/http `CorsMiddleware` | a browser reads error responses only with CORS headers (WHATWG Fetch §3.2) |
| `ErrorBoundary` | http `ProblemDetailsMiddleware`, rest-api `RestProblemMiddleware` | exceptions from every layer inside become RFC 9457 responses |
| `Transport` | http `ClientCertificateMiddleware`, `TrailingSlashMiddleware` | transport checks before any work |
| `Throttle` | kariricode/rate-limiter `RateLimitMiddleware` | credential guessing is throttled before credentials are checked (ASVS 5.0 V6.3.1) |
| `Authentication` | kariricode/authenticator `HttpAuthenticationMiddleware` | the identity the next slots read |
| `Tenancy` | kariricode/tenancy `TenantMiddleware` | the tenant may come from the identity |
| `Localization`, `Authorization` | — | the locale may come from the tenant; authorization needs identity and tenant |
| `Application` | the application's own | next to the handler |

`fromContainer()` resolves every id when the kernel is built and refuses a
handler or middleware of the wrong kind (9320, 9321) or one the container
cannot build (9322), so a typo fails at boot. Without an error boundary,
exceptions pass through unchanged; kariricode/runtime answers them with a
generic 500 and logs them, or reports each one once, under a correlation
ID, through kariricode/error-handling's net when its provider is listed.

## ARFA core

The types of the ARFA 1.3 Core ([ADR-015](docs/adr/ADR-015-arfa-core.md))
are under the compatibility promise since 4.4.0
([ADR-016](docs/adr/ADR-016-flows-on-every-protocol.md)). A flow prepares the input, runs the
state through the pipeline and lets the rules reconfigure the next run:

```php
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Http\FlowHandler;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

$flow = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): array => array_map(static fn(mixed $value): string => trim((string) $value), (array) $raw),
        validate: static fn(mixed $clean): array => ctype_digit($clean['quantity'] ?? '')
            ? []
            : [new PreparationError(field: 'quantity', code: 'integer', message: 'The quantity must be a whole number.')],
        transform: static fn(mixed $clean): array => ['quantity' => (int) $clean['quantity']],
        construct: static fn(mixed $ready): array => $ready,
    ),
    pipeline: new StatePipeline([
        Stage::data('price', static fn(array $order): array => [...$order, 'total' => $order['quantity'] * 25]),
    ]),
    retention: RetentionPolicy::full(),
);

$result = $flow->run(['quantity' => ' 4 ']);
assert($result->run?->state->data === ['quantity' => 4, 'total' => 100]);
assert($result->run->state->version === 2 && $result->run->state->hasIntactHistory());

$rejected = $flow->run(['quantity' => 'four']);
assert($rejected->isRejected() && $rejected->errors[0]->field === 'quantity');

// one route over HTTP: decode the request, run the flow, encode the result
$orders = new FlowHandler(
    flow: $flow,
    decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
    encode: static fn(FlowResult $result): ResponseInterface => $result->isRejected()
        ? new Response(422, '', [], \KaririCode\Http\Core\Message\Stream::fromString(json_encode(array_map(static fn(PreparationError $error): string => $error->message, $result->errors), JSON_THROW_ON_ERROR)))
        : new Response(201, '', [], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($result->run?->state->data, JSON_THROW_ON_ERROR))),
);

$created = $orders->handle((new ServerRequest('POST', '/orders'))->withParsedBody(['quantity' => '4']));
assert($created->getStatusCode() === 201 && (string) $created->getBody() === '{"quantity":4,"total":100}');
assert($orders->handle((new ServerRequest('POST', '/orders'))->withParsedBody(['quantity' => 'four']))->getStatusCode() === 422);
```

The processor family plugs in through the ports of kariricode/contract:
kariricode/sanitizer's `SanitizationProcessor`, kariricode/validator's
`ValidationProcessor` and kariricode/transformer's `TransformationProcessor`
implement `Sanitizer`, `Validator` and `Transformer`, each with its rule
map, and `Preparation::through()` takes them as they are (ADR-021):

```php
// illustrative: the processors and their engines come from kariricode/sanitizer, validator and transformer
$preparation = Preparation::through(
    sanitizer: new SanitizationProcessor(new SanitizerEngine(), ['email' => ['trim', 'lower_case'], 'quantity' => ['to_int']]),
    validator: new ValidationProcessor(new ValidatorEngine(), ['email' => ['required', 'email'], 'quantity' => ['required', 'integer', 'positive']]),
    transformer: null,   // the clean input reaches construct as it is
    construct: static fn(array $ready): PlaceOrder => new PlaceOrder(...$ready),
);
```

The phases of a hand-built `Preparation` may also hand back the engines'
`SanitizationResult`, `ValidationResult` and `TransformationResult`, which
it unwraps; the kernel depends on none of those packages.

Invalid input never becomes state. A stage that fails stops the run
with 9343 by default, the error kept in the state; one that refuses, with an
exception that is the caller's fault (`Conflict`, `NotFound`,
`PermissionDenied`…), stops it with that exception, so a 409 stays a 409
(ADR-026). `ErrorStrategy::Accumulate`
collects the errors and runs on. Timestamps are nanoseconds since the Unix
epoch from the PSR-20 clock a flow or a state is given, the system clock by
default. A retention policy keeps every transition unless you choose
otherwise, and `sealedWith()` encrypts what it keeps with functions you
supply. [Run input through the ARFA flow](docs/how-to/run-input-through-the-arfa-flow.md)
covers state, retention, sealing, the clock, strategies, the DPO phases and
adaptive rules; [The cost of the ARFA core](docs/explanation/the-cost-of-the-arfa-core.md)
measures what the state and its hashes cost.

### On an event loop

The same flow runs by ARFA's Algorithm 2 when it is given a
`PromiseFactory` of kariricode/contract
([ADR-018](docs/adr/ADR-018-the-asynchronous-pipeline.md)): `runAsync()`
prepares the input at once and returns a promise before the first stage
runs; a stage may return the next state or a promise of it, and the
strategies act on the chain. kariricode/async implements the port on its
event loop:

```php
// illustrative: needs kariricode/async, which this package does not install
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\EventLoop\LoopFactory;
use KaririCode\Framework\Core\Flow\FlowResult;

$loop = LoopFactory::create();
$promises = new PromiseFactory($loop); // or the container's KaririCode\Contract\Async\PromiseFactory, bound by AsyncServiceProvider

$flow->runAsync(input: ['quantity' => ' 4 '], promises: $promises)->then(
    static fn(FlowResult $result): mixed => print json_encode($result->run?->state->data) . "\n", // {"quantity":4,"total":100}
    static fn(\Throwable $error): mixed => print $error->getMessage() . "\n",                   // 9343, 9344, or what a stage raised
);
$loop->run();
```

`runAsync()` never throws: what `run()` would throw rejects the promise.
`FlowEdge::handleAsync()` serves an edge the same way, with `observe` and
`encode` running once the result settles. The package still declares
ARFA level 1: level 2 also needs non-blocking drivers for the stages and
a way to detect a blocking call ([ADR-017](docs/adr/ADR-017-the-reactive-and-full-levels.md)).

## Integration

The `Integration` namespace serves flows to the components that run them
([ADR-022](docs/adr/ADR-022-the-integration-adapters.md)). Each adapter is
typed against the released package, loads only where that package is
installed, and comes with the encoder its protocol needs:

| Adapter | Package | What it does |
|---|---|---|
| `Integration\Console\FlowCommand`, `ConsoleCall` | kariricode/console 6 or 7 | a command whose edge receives the input and the output; `FlowCommand::report()` exits 0, or prints each error of a rejected input, escaped, and exits 65 (`EX_DATAERR`); a refusal of a stage prints its message and exits with the code of its family, 66 for a `NotFound` (ADR-027) |
| `Integration\Queue\FlowJobHandler`, `QueueDelivery` | kariricode/queue ^6.4 | the handler of a job whose edge receives the job and its envelope; `FlowJobHandler::settle()` sends a job whose input the flow rejects to the dead-letter queue at once, with the errors as data (9371), `FlowJobHandler::forFlow()` builds the handler with it, and an encoder that answers anything but `null` fails the job (9374) |
| `Integration\Observability\FlowTelemetry` | kariricode/observability 6 or 7 | the `observe` closure of a `FlowEdge` or a `FlowHandler`, and `failed()` its `observeFailure`: `flow.runs` by outcome, with `error.type` for a run that threw, `flow.preparation.errors` by code, `flow.duration_ms`, `flow.stage.duration_ms` |
| `Integration\Observability\BootTelemetry` | kariricode/observability 6 or 7 | `framework.boot.duration_ms` and `framework.boot.providers` of a `BootReport` |
| `Integration\Grpc\FlowService` | kariricode/grpc 6 | a service whose methods are edges of `GrpcRequest`; `FlowService::reply()` answers OK with your message, or INVALID_ARGUMENT with a FieldViolation per error; a method without an edge is UNIMPLEMENTED |
| `Integration\GraphQL\FlowResolver`, `GraphQLCall` | kariricode/graphql 6 | a field's resolver; `FlowResolver::data()` returns your value, or reports a rejection as the field's error with every violation in its extensions (9373) |
| `Integration\WebSocket\FlowMessageHandler`, `WebSocketCall` | kariricode/websocket 6 | each whole message through the edge; `FlowMessageHandler::reply()` sends your answer, or the failure message with every error |

A flow becomes a console command in one expression:

```php
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\Tracer;

$flow = new Flow(
    preparation: new Preparation(
        sanitize: static fn(mixed $raw): array => array_map(static fn(mixed $value): string => trim((string) $value), (array) $raw),
        validate: static fn(mixed $clean): array => ctype_digit($clean['quantity'] ?? '')
            ? []
            : [new PreparationError(field: 'quantity', code: 'integer', message: 'The quantity must be a whole number.')],
        transform: static fn(mixed $clean): array => ['quantity' => (int) $clean['quantity']],
        construct: static fn(mixed $ready): array => $ready,
    ),
    pipeline: new StatePipeline([
        Stage::data('price', static fn(array $order): array => [...$order, 'total' => $order['quantity'] * 25]),
    ]),
    retention: RetentionPolicy::full(),
);
$metrics = new MetricRegistry();
$telemetry = new FlowTelemetry(new ObservabilityFacade(new StructuredLogger(), $metrics, new Tracer()), 'orders.place');

$console = ConsoleServiceProvider::buildApplication('shop', '1.0.0')->add(new FlowCommand(
    name: 'orders:place',
    description: 'Places an order.',
    edge: new FlowEdge(
        flow: $flow,
        decode: static fn(ConsoleCall $call): array => ['quantity' => $call->input->getArgument('quantity')],
        encode: FlowCommand::report(...),
        observe: $telemetry(...),
        observeFailure: $telemetry->failed(...),
    ),
    configure: static function (InputDefinition $definition): void {
        $definition->addArgument(new ArgumentDescriptor(name: 'quantity', description: 'How many.'));
    },
));

assert($console->run('orders:place', new ArrayInput(['quantity' => ' 4 ']), new BufferedOutput())->exitCode === ExitCode::Success);
$refused = $console->run('orders:place', new ArrayInput(['quantity' => 'four']), $output = new BufferedOutput());
assert($refused->exitCode === ExitCode::DataError && str_contains($output->fetch(), 'quantity: The quantity must be a whole number.'));
assert($metrics->collect()->counters['flow.runs{flow=orders.place,outcome=rejected}']->value() === 1.0);
```

A rejected run is kariricode/contract's `ValidationResult`, so
`Failure::invalid($result)` gives the failure each protocol package
encodes, which is what the encoders above send; on HTTP,
kariricode/http's `ProblemDetails::encode(Failure::invalid($result))`
answers it as an RFC 9457 body, and on SSE `SseEvent::failure()` as an
`error` event.
[Serve a flow on any protocol](docs/how-to/serve-a-flow-on-any-protocol.md)
also runs a flow as a queued job, a gRPC method, a GraphQL field and a
WebSocket endpoint, and exports its runs. What a stage refuses
is an answer of the command, and reaches the queue or the server unchanged;
what fails in one reaches them, and the console's `Application`, as 9343:
their own policies decide the exit code, the retry or the status. `FlowEdge` is generic over the
native request since 6.2.0, so PHPStan and Psalm check a decoder typed on
its request, such as `ConsoleCall` or `GrpcRequest`. composer.json keeps the majors the
adapters were not tested on out with `conflict`.

## Paths

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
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

- Discovery reads the providers packages declare in their composer.json ([ADR-021](docs/adr/ADR-021-the-ecosystem-integration.md)); the components declare theirs in their next releases, and until then an application lists them or declares them in its own composer.json. Middleware is never discovered: it needs its configuration, and its place is the application's call. Attribute discovery stays withdrawn ([ADR-004](docs/adr/ADR-004-attribute-discovery.md)).
- A discovered provider is built with no argument; one that needs its configuration is passed in by the application, or its package is kept out with `dont-discover`.
- Under PHP-FPM every request boots: `PackageManifest::cached()` reads the application's composer.json, stats both Composer files and reads its JSON cache each time (the `framework-boot` lane measures it); a long-running runtime boots once.
- Middleware cannot be added after the HTTP kernel is built; build another kernel instead ([ADR-006](docs/adr/ADR-006-http-kernel.md)).
- A boot that failed cannot be retried on the same container (9310): build a new application ([ADR-001](docs/adr/ADR-001-two-phase-boot.md)).
- The console and queue kernels need their packages installed; no kernel probes for a package it does not depend on ([ADR-010](docs/adr/ADR-010-console-and-queue-kernels.md)).
- The kernel never reads `getenv()` or `$_ENV`: the environment comes from an `EnvironmentResolver` you bind ([choose the environment](docs/how-to/choose-the-environment.md)).
- Adaptive rules compare one run's metrics, Above or Below a threshold; percentiles and error rates over many requests need a worker runtime (ARFA level 3).
- At ARFA level 1 a flow's `$next` serves the next input of the same request; no rule brings a skipped stage back, so a flow kept across requests stays reconfigured (ARFA 1.3 §6.4 keeps cross-request adaptation for level 3). `FlowHandler` runs the flow it was built with for every request: the `$next` of one request reaches its encoder and goes no further.
- Every state serializes its data and hashes it with SHA-256 (ARFA 1.3 invariant I4): the cost grows with the size of the data, about 0.12 ms per state for 130 KB on the CI runner, machine-specific ([measured](docs/explanation/the-cost-of-the-arfa-core.md)).
- Timestamps have microsecond precision, the finest wall-clock time PHP reads; ARFA 1.3 §4.2.1 asks for nanoseconds, and the Specification accepts the platform's precision (E-071).
- The package declares ARFA level 1. The pipeline runs on promises since 5.0.0 ([ADR-018](docs/adr/ADR-018-the-asynchronous-pipeline.md)); the Reactive level also needs non-blocking drivers and a check for blocking calls, and the Full level metrics across requests, planned in [ADR-017](docs/adr/ADR-017-the-reactive-and-full-levels.md).
- On an event loop, a stage on a blocking driver stalls every request on the loop, and nothing reports it yet.
- Psalm 6.19 cannot infer what `then()` returns when a handler returns a promise; `psalm.xml` suppresses that one issue for the arguments of `Promise::then`, and PHPStan checks them (SPEC-001 L-13).
- Pipeline data is dynamically typed: a stage receives `mixed` and narrows it.

## Errors

Each code of block 9300–9399 (prefix FW) has its own final class, built only
by its named constructors, one per rule
([ADR-019](docs/adr/ADR-019-one-class-per-failure.md)). The interfaces
`ConfigurationException`, `ProviderException`, `FlowConfigurationException`
and `FlowException` take the failures of their codes.

| Code | Exception | Interface | Family | Named constructors | When |
|---|---|---|---|---|---|
| 9300 | `InvalidBasePathException` | `ConfigurationException` | Configuration | `notAReadableDirectory()` | the base path is not an absolute path to a readable directory |
| 9301 | `NotAProviderException` | `ConfigurationException` | Configuration | `atPosition()` | a provider entry is not a provider |
| 9302 | `DuplicateProviderException` | `ConfigurationException` | Configuration | `listedTwice()` | a provider class is listed twice |
| 9303 | `InvalidEnvironmentException` | `ConfigurationException` | Configuration | `fromVariable()` | APP_ENV names no environment |
| 9304 | `InvalidPathException` | `ConfigurationException` | Configuration | `outsideBase()` | a path leaves the base path |
| 9305 | `ManifestUnreadableException` | `ConfigurationException` | Configuration | `installedMissing()`, `rootMissing()`, `unreadable()`, `notJson()`, `malformed()` | the application's composer.json or Composer's installed.json is missing, unreadable, not JSON or not Composer's layout |
| 9306 | `UndiscoverableProviderException` | `ConfigurationException` | Configuration | `classMissing()`, `notAProvider()`, `unconfigured()`, `notAClassName()` | a provider a package declares does not exist, is no ServiceProvider, needs arguments nobody passed, or is no class name |
| 9307 | `ManifestUnwritableException` | `ConfigurationException` | Configuration | `atPath()` | the cache file of the package manifest cannot be written |
| 9310 | `AlreadyBootedException` | `ConfigurationException` | Configuration | `onThisContainer()` | the container has booted an application already, or a boot on it failed |
| 9311 | `ResolvedWhileRegisteringException` | `ConfigurationException` | Configuration | `service()` | a service was resolved while providers registered |
| 9312 | `RegistrationFailedException` | `ProviderException` | ContainerFailure | `inProvider()` | a provider threw while registering |
| 9313 | `BootFailedException` | `ProviderException` | ContainerFailure | `inProvider()` | a provider threw while booting |
| 9320 | `NotARequestHandlerException` | `ConfigurationException` | Configuration | `resolvedTo()` | the kernel's handler is of the wrong kind |
| 9321 | `NotAMiddlewareException` | `ConfigurationException` | Configuration | `resolvedTo()` | a middleware of the kernel is of the wrong kind |
| 9322 | `ServiceUnresolvableException` | `ConfigurationException` | Configuration | `requestHandler()`, `middleware()` | the container cannot resolve the kernel's handler or a middleware |
| 9323 | `DuplicateMiddlewareException` | `ConfigurationException` | Configuration | `inStack()` | a middleware stack lists one middleware twice |
| 9330 | `InvalidMetadataException` | `FlowConfigurationException` | Configuration | `entry()` | state metadata that is not a map of scalars |
| 9331 | `InvalidRetentionException` | `FlowConfigurationException` | Configuration | `belowOne()` | a bounded retention below one |
| 9332 | `UnhashableDataException` | `FlowException` | Configuration | `forState()` | the state's data does not serialize, so it has no hash |
| 9340 | `InvalidStageNameException` | `FlowConfigurationException` | Configuration | `malformed()` | a stage name outside the alphabet |
| 9341 | `DuplicateStageException` | `FlowConfigurationException` | Configuration | `listedTwice()` | a stage listed twice |
| 9342 | `ErrorHandlerMismatchException` | `FlowConfigurationException` | Configuration | `customWithoutHandler()`, `handlerWithoutCustom()` | an error handler for the wrong strategy, or none for Custom |
| 9343 | `StageFailedException` | `FlowException` | Runtime | `halted()` | a stage failed and the strategy halted (the state is in `$state`) |
| 9344 | `NotAStateException` | `FlowException` | Configuration | `returnedBy()` | a stage returned no state |
| 9345 | `UnknownStageException` | `FlowConfigurationException` | Configuration | `toSkip()` | a skipped stage the pipeline does not have |
| 9350 | `NotAPreparationErrorException` | `FlowException` | Configuration | `returned()`, `listHolding()`, `invalidWithoutErrors()` | the validation phase returned something other than a list of PreparationError or a consistent kariricode/contract ValidationResult |
| 9360 | `InvalidRuleException` | `FlowConfigurationException` | Configuration | `unknownMetric()`, `notFinite()`, `notAThresholdRule()` | a malformed threshold rule, or an entry that is no rule |
| 9361 | `TooManyRulesException` | `FlowConfigurationException` | Configuration | `above()` | more than 32 rules |
| 9370 | `NotAnExitCodeException` | `ConfigurationException` | Configuration | `fromEncoder()` | the encoder of a `FlowCommand` answered something other than an `ExitCode` |
| 9371 | `JobRejectedException` | — | Validation | `byFlow()` | the flow rejected the input of a queued job; `FlowJobHandler::settle()` throws it as the cause of the queue's `PermanentFailureException` |
| 9372 | `NotAGrpcResponseException` | `ConfigurationException` | Configuration | `fromEncoder()` | the encoder of a method of a `FlowService` answered something other than a `GrpcResponse` |
| 9373 | `InputRejectedException` | — | Validation | `byFlow()` | the flow rejected the arguments of a GraphQL field; kariricode/graphql's `ClientSafe`, so the response shows its errors |
| 9374 | `JobNotSettledException` | `ConfigurationException` | Configuration | `fromEncoder()` | the encoder of a `FlowJobHandler` answered something other than `null`; the cause of the queue's `PermanentFailureException` |

Every exception implements `FrameworkException` and carries a
`FrameworkCode` in `$errorCode`; messages name variables, classes, stages and
service ids, never rejected values, paths or nested messages. What a failure
names is typed data: `$provider`, `$package`, `$composerFile`, `$cacheFile`,
`$id`, `$type`, `$stage`, `$state`, `$limit`, `$jobId`, `$errors`.

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). The [Exception 3 migration quality record](docs/quality/QD-EXCEPTION3-MIGRATION.md) gives the current candidate evidence and its scope; the earlier [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) remains historical.

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | FW 9300–9399 |

## Compatibility

The 85 public types tagged `@api` are covered, the kernel's and the exceptions' 45, the ARFA core's 29 and the Integration adapters' 11 ([ADR-016](docs/adr/ADR-016-flows-on-every-protocol.md), [ADR-018](docs/adr/ADR-018-the-asynchronous-pipeline.md)): within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8 §32.3). The 3 types tagged `@internal` are implementation: other packages do not use them, and they may change in any release. Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

### Exception 3 migration

This release requires `kariricode/exception:^3.0`; Exception 2.x is not supported.
Update compatible protocol adapters and the application exception handling together.
The examples use Dependency Injection 5.4.1, gRPC 6.1 and Queue 6.4.
The shared ClientSafe contract and GraphQL refusal preserve FW_9373 and the field extensions.
Code that catches the legacy `InvalidFailureException` when calling
`Failure::invalid()` must catch `ValidResultIsNoFailureException` instead.

### From 6.4

6.5.0 changes no signature. **If you catch `StageFailedException` to read a
refusal in its cause, catch the refusal itself.** An `Exception` whose family
is the caller's fault (`Category::isClientFault()`: Validation, Protocol,
NotFound, Unauthenticated, PermissionDenied, Conflict, ResourceExhausted) now
reaches the caller as the stage threw it, without the state of the run. An
HTTP flow that answered 500 for a missing item answers 404. Any other
`Exception` still arrives inside `StageFailedException` (9343).

### From 6.3

6.4.0 changes no signature. **Check the encoder of each `FlowJobHandler`**:
it must return `null` for a job that is done. An encoder that returned the
rejection, or anything else, had its job recorded as completed; the job now
goes to the dead-letter queue (9374). `FlowJobHandler::forFlow()` builds the
handler with the right encoder. To export the runs that throw, pass
`FlowTelemetry::failed()` as `observeFailure`. kariricode/console 7 and
kariricode/observability 7 install next to the framework.

### From 6.2

6.3.0 adds the protocol adapters and breaks nothing at run time.
`FlowResult` implements kariricode/contract's `ValidationResult`, with a
new `$isValid` property, and `PreparationError` its `ValidationError`. The
6.3.0 release required kariricode/exception `^2.1`, and composer.json conflicts
with kariricode/grpc, graphql and websocket below 6.0 and from 7.0 on.

### From 6.1

6.2.0 adds the `Integration` namespace and breaks nothing at run time.
`FlowEdge` is generic over the native request (`@template TRequest`): a
variable or a return type that names a `FlowEdge` may need its request
type, `FlowEdge<ConsoleCall>`, for PHPStan's and Psalm's generics checks.
composer.json now conflicts with kariricode/console, queue and
observability below 6.0 and from 7.0 on.

### From 6.0

6.1.0 adds and breaks nothing. `HttpKernel::fromContainer()` also takes a
`MiddlewareStack`; `boot()` binds a PSR-20 `ClockInterface` when the
container holds none, so a provider that reads one from the container,
such as kariricode/circuit-breaker's and kariricode/orm's, now shares the
kernel's; a container that binds its own clock before the boot keeps it.

### From 5.x

6.0.0 gives each failure its own final class (ADR-019). The codes keep their
values.

| 5.x | 6.0 |
|---|---|
| `ConfigurationException::invalidBasePath()`, `notAProvider()`, `duplicateProvider()`, `invalidEnvironment()`, `invalidPath()` | `InvalidBasePathException::notAReadableDirectory()`, `NotAProviderException::atPosition()`, `DuplicateProviderException::listedTwice()`, `InvalidEnvironmentException::fromVariable()`, `InvalidPathException::outsideBase()` |
| `ConfigurationException::alreadyBooted()`, `resolvedWhileRegistering()` | `AlreadyBootedException::onThisContainer()`, `ResolvedWhileRegisteringException::service()` |
| `ConfigurationException::notARequestHandler()`, `notAMiddleware()` | `NotARequestHandlerException::resolvedTo()`, `NotAMiddlewareException::resolvedTo()` |
| `ConfigurationException::serviceUnresolvable($role, $id, $previous)` | `ServiceUnresolvableException::requestHandler($id, $previous)`, `middleware($id, $previous)` |
| `ProviderException::registrationFailed()`, `bootFailed()` | `RegistrationFailedException::inProvider()`, `BootFailedException::inProvider()` |
| `FlowConfigurationException::invalidMetadata()`, `invalidRetention()`, `invalidStageName()`, `duplicateStage()`, `unknownStage()` | `InvalidMetadataException::entry()`, `InvalidRetentionException::belowOne()`, `InvalidStageNameException::malformed()`, `DuplicateStageException::listedTwice()`, `UnknownStageException::toSkip()` |
| `FlowConfigurationException::errorHandlerMismatch()` | `ErrorHandlerMismatchException::customWithoutHandler()`, `handlerWithoutCustom()` |
| `FlowConfigurationException::invalidRule()`, `tooManyRules()` | `InvalidRuleException::unknownMetric()`, `notFinite()`, `notAThresholdRule()`, `TooManyRulesException::above()` |
| `FlowException::unhashableData()`, `stageFailed()`, `notAState()` | `UnhashableDataException::forState()`, `StageFailedException::halted()`, `NotAStateException::returnedBy()` |
| `FlowException::notAPreparationError($found)` | `NotAPreparationErrorException::returned()`, `listHolding()`, `invalidWithoutErrors()` |

- The four 5.x classes are interfaces now, so a `catch` of them keeps
  working; `FlowException::$state` is `StageFailedException::$state`.
- 9332, 9344 and 9350 are Configuration failures, no longer Runtime ones
  (E-076): only the code of the application can fix them. A `catch` of
  `KaririCode\Contract\Exception\Runtime` no longer takes them.
- The tests and the guides run against kariricode/http 6.0.

### From 4.x

The bridges, the framework's own providers, the bootstrapper chain, the
console kernel, `AbstractDpo`, the buses, `AggregateRoot`, the `app()`
helpers and `ApplicationTestCase` are withdrawn (ADR-007, ADR-009,
ADR-010, ADR-013); each component's own provider replaces the bridges.
`ServiceProvider` and `BindableContainer` now come from
`KaririCode\Contract\DI` (ADR-005). The CHANGELOG lists every change and
the defects each one fixes.

## Development

The quality gates run through KaririCode Devkit (`kcode` 1.14.0), with the
configs committed at the root; there is no QA tool in `require-dev` (only
kariricode/http, which the suites build messages with, and
kariricode/dependency-injection, the container the guides' examples boot,
ADR-014), no Docker and no Makefile.

```bash
composer install     # the runtime and the development packages, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # style, PHPStan, Psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
composer sbom        # CycloneDX 1.5 to sbom.cdx.json
composer bench       # timings of the ARFA core on this machine
composer perf-cachegrind  # its instructions against the baseline, where Valgrind is installed
```

| Gate | Result |
|---|---|
| Tests | unit, integration and conformance suites, in memory |
| Static analysis | PHPStan level max (strict and PHPUnit rules), Psalm error level 1 |
| Mutation testing | MSI recorded in the [migration quality record](docs/quality/QD-EXCEPTION3-MIGRATION.md) |
| Complexity | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15 |
| Performance | `kcode perf:audit` (§13.3); the instructions of the ARFA core and of the HTTP kernel, in the `opcache` and `jit` modes, against [a baseline](tools/quality/devkit-instructions.json) (§13.4, [ADR-020](docs/adr/ADR-020-the-kernel-lane.md)) |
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
- [The ecosystem map](docs/explanation/the-ecosystem-map.md): where each
  component plugs into the kernel, and what is missing
- [SPEC-001: kariricode/framework](docs/spec/SPEC-001-framework.md)
- [Run input through the ARFA flow](docs/how-to/run-input-through-the-arfa-flow.md):
  state, retention, error strategies, the DPO gateway and adaptive rules
- [Serve a flow on any protocol](docs/how-to/serve-a-flow-on-any-protocol.md):
  `FlowEdge` for the command line, gRPC and GraphQL, and the export of each run
- [Architecture decision records](docs/adr) (21)
- [QD-V480-COMPLIANCE: kariricode/framework](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/framework 5.0.0](docs/quality/QD-V460-COMPLIANCE.md)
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

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
