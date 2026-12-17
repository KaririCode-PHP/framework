# How to serve the application with kariricode/runtime

Serve the kernel in production with kariricode/runtime, which runs the same
PSR-15 handler on PHP-FPM and, in worker mode, on FrankenPHP, RoadRunner and
Swoole: install it, split the composition root into a bootstrap file and an
entry script, and keep the services fit for a process that serves many
requests. The examples need kariricode/runtime and the components they list,
which this package does not install, so they are marked as illustrative; the
[tutorial](../tutorials/first-application.md) builds a smaller application
that runs as written.

## Install

The four drivers use kariricode/http from the [native HTTP change](https://github.com/KaririCode-PHP/runtime/pull/11)
onward. Runtime v4.1.0 predates this change and still needs its original
driver dependencies. To reproduce the tested revision before a tagged
release, pin the development commit below and commit the resulting Composer
lock. For production, use a stable release containing this change once available.

```bash
# FrankenPHP, Swoole or PHP-FPM
composer require 'kariricode/runtime:dev-main#d29b2cb52c5156f040f7cb9976e98fbd599e54f9' 'kariricode/http:^4.2'

# RoadRunner also needs the worker and HTTP bridge
composer require spiral/roadrunner-http spiral/roadrunner-worker
```

The process-level net is optional ([Report every failure once](#report-every-failure-once)):

```bash
composer require kariricode/error-handling
```

## Build the application in a bootstrap file

`bootstrap/app.php` builds and boots the application once and returns it with
its HTTP kernel. This one uses kariricode/http's router, the tenancy component,
kariricode/configurator's environment resolver and kariricode/error-handling's
net:

```php
// illustrative: needs kariricode/configurator, kariricode/error-handling, kariricode/http, kariricode/runtime and kariricode/tenancy
// bootstrap/app.php
use KaririCode\Configurator\Environment\SystemEnvironmentResolver;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Http\Core\Middleware\CorsMiddleware;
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
        new ErrorHandlingServiceProvider(
            correlate: static fn(): ?string => $_SERVER['HTTP_X_REQUEST_ID'] ?? null,
        ),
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

The tenancy provider is listed before the runtime's and still uses the
runtime's request sandbox in its `boot()`: every provider has registered by
then ([Why the boot has two phases](../explanation/two-phase-boot.md)).

## Serve it from the entry script

`public/index.php` takes the kernel and hands it to the runtime, which the
runtime's provider has bound in the container:

```php
// illustrative: needs kariricode/runtime and the bootstrap file above
// public/index.php
[$application, $kernel] = require dirname(__DIR__) . '/bootstrap/app.php';

$application->container->get(KaririCode\Runtime\Runtime::class)->run($kernel);
```

The same file serves every runtime. kariricode/runtime picks the driver from
the environment of the process:

| Driver | Selected when |
| --- | --- |
| FrankenPHP | `frankenphp_handle_request()` exists and `FRANKENPHP_WORKER` is set |
| RoadRunner | `RR_MODE=http` |
| Swoole | `KARIRICODE_RUNTIME_DRIVER=swoole`, never by detection |
| PHP-FPM | otherwise, FrankenPHP's classic mode, CGI and mod_php included |

On PHP-FPM, each request runs the bootstrap again. The worker drivers run it
once per worker and serve many requests with the same application, which
removes the bootstrap's cost from each request; how much that saves depends
on the bootstrap, so measure it with your application. A driver whose
requirements are missing stops the start with RT_9401, naming what is
missing.

## Report every failure once

kariricode/error-handling's provider binds the process-level net in the
container under kariricode/contract's `ErrorHandling\ErrorHandler`, and the
runtime's `run()` installs it before the driver serves (kariricode/runtime's
ADR-009, kariricode/error-handling's ADR-007). With it:

- a PHP warning in a request becomes an `ErrorException`, which the runtime
  answers with its generic 500;
- each failed request is reported once, under a correlation ID, to the
  container's PSR-3 logger when one is bound and to the PHP error log
  otherwise, in place of the runtime's own log record;
- a fatal error is reported and answered by the net.

The correlate closure in the bootstrap file quotes the request's
`X-Request-Id`, which PHP-FPM and FrankenPHP put in `$_SERVER` for each
request; under RoadRunner and Swoole it finds none, and each incident gets a
new ID. A warning the application used to ignore now fails the request, so
try the net where the warnings are known. Booting installs nothing, so a
test that boots the application keeps PHPUnit's handlers. Without the
provider nothing changes: PHP's handlers stay, and the runtime logs each
failure through PSR-3.

## Keep the services fit for a worker

In worker mode the objects the bootstrap built live as long as the worker:

- **No request state in services.** The kernel and its middleware are built
  once and shared by every request, so they keep nothing of one request. State
  that belongs to a request (the tenant, the user, the locale) lives in a
  service the runtime's sandbox snapshots before a request and restores after
  it; see the RequestSandbox section of kariricode/runtime's README.
- **Bindings are configuration.** Bind while providers register, never per
  request: the container is only read once the application serves.
- **Exceptions reach the runtime.** The kernel lets them through; the runtime
  answers `{"error":"Internal Server Error"}`, so the client never sees a
  detail, and logs each one, or reports it through the net
  ([Report every failure once](#report-every-failure-once)). Answer the ones
  the client can act on first, with a middleware
  ([Build the HTTP pipeline](build-the-http-pipeline.md#turn-exceptions-into-responses)).
- **Workers are recycled.** The runtime stops a worker after
  `KARIRICODE_MAX_REQUESTS` requests or when its memory passes
  `KARIRICODE_MEMORY_LIMIT_MB`, and the server starts a fresh one, which boots
  the application again.

## Related

- kariricode/runtime's README: drivers, the request sandbox, lifecycle hooks,
  recycling, the error handler and the server configurations.
- kariricode/error-handling's README: the net, its reporters, correlation IDs
  and the provider.
- [ADR-006](../adr/ADR-006-http-kernel.md): the boundary between the kernel and
  the runtime.
- [Build the HTTP pipeline](build-the-http-pipeline.md): the kernel the entry
  script hands to the runtime.
