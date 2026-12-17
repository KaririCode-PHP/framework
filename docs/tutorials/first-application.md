# Tutorial: build your first application

In this tutorial you build a small HTTP application with the kernel: a request
handler that reports the status of the application, a service provider that
binds it in a container, a middleware that gives every request an identifier,
and an entry script that PHP's built-in web server can serve. On the way you
meet the four things every application of the kernel has: a container, the
providers, the boot and the HTTP kernel.

You need PHP 8.4 or later, Composer and a terminal. No other KaririCode package
is assumed; [Why the boot has two phases](../explanation/two-phase-boot.md)
explains the design when you want to know it.

## 1. Install

Create a directory for the application and add three packages:

```bash
mkdir status-app && cd status-app
composer require kariricode/framework kariricode/dependency-injection kariricode/http
```

- `kariricode/framework` is the kernel: it boots providers and serves HTTP.
- `kariricode/dependency-injection` is the container the kernel boots on. The
  kernel accepts any container that implements kariricode/contract's
  `BindableContainer`; this one does.
- `kariricode/http` builds the HTTP requests and responses (PSR-7). Any PSR-7
  implementation works.

Every example below is a complete script. To run one, save it in that
directory as `app.php` with these two lines on top, then run `php app.php`:

```php
<?php
require 'vendor/autoload.php';
```

An `assert()` in an example states what the code returns; with
`zend.assertions=1`, the setting of PHP's development configuration, the script
stops at one that does not hold.

## 2. Answer one request

The kernel serves PSR-15 request handlers: objects with one method that takes a
request and returns a response. Here is one, called directly, without the
kernel:

```php
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StatusHandler implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode(['status' => 'ok'], JSON_THROW_ON_ERROR)));
    }
}

$response = (new StatusHandler())->handle(new ServerRequest('GET', '/'));

assert($response->getStatusCode() === 200);
assert((string) $response->getBody() === '{"status":"ok"}');
```

Nothing in the handler depends on the kernel, so it can be tested as you see
here and reused by any PSR-15 server. kariricode/http's router is such a
handler too: it picks another handler by the path of the request.

## 3. Let the application build it

An application does not build its services itself. A **service provider**
tells the container how to build them, and the application **boots** the
providers it is given. The handler now reports the environment the application
runs in, which the container supplies:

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
        $status = ['status' => 'ok', 'environment' => $this->environment->value];

        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($status, JSON_THROW_ON_ERROR)));
    }
}

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(
            StatusHandler::class,
            static fn (BindableContainer $services): StatusHandler => new StatusHandler($services->get(Environment::class)),
            singleton: true,
        );
    }

    public function boot(): void {}
}

$container = new Container();
$application = Application::create(
    basePath: __DIR__,
    environment: Environment::Local,
    container: $container,
    providers: [new AppServiceProvider()],
);

$report = $application->boot();

assert($report->providers === [AppServiceProvider::class]);
assert($container->get(Environment::class) === Environment::Local);

$kernel = HttpKernel::fromContainer(container: $container, handler: StatusHandler::class);
$response = $kernel->handle(new ServerRequest('GET', '/'));

assert((string) $response->getBody() === '{"status":"ok","environment":"local"}');
```

What happened, in order:

1. `Application::create()` checked its arguments: the base path must be a
   readable directory, and each provider a `ServiceProvider` listed once.
2. `boot()` bound the application and its `Environment` in the container, then
   called `register()` on every provider. A provider only **binds** there: the
   factory that builds `StatusHandler` is stored, not run. When it runs, the
   container passes itself to it.
3. Then `boot()` called every provider's `boot()`, which may use the services
   of all of them. This one has nothing to do.
4. `HttpKernel::fromContainer()` resolved `StatusHandler` from the container,
   once: the closure ran now, after the boot, so `Environment` was there to
   resolve.

`register()` may not resolve anything: `$container->get()` called directly
inside `register()` stops the boot with an error. The factory may, because it
runs later. [Write a service provider](../how-to/write-a-service-provider.md)
covers the rules.

## 4. Add a middleware

A PSR-15 middleware sits in front of the handler: it receives the request,
may change it, passes it on and may change the response. This one gives each
request an identifier and returns it in a header:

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
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StatusHandler implements RequestHandlerInterface
{
    public function __construct(private readonly Environment $environment) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $status = ['status' => 'ok', 'environment' => $this->environment->value, 'request' => $request->getAttribute('requestId')];

        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($status, JSON_THROW_ON_ERROR)));
    }
}

final class RequestIdMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = bin2hex(random_bytes(8));

        return $handler->handle($request->withAttribute('requestId', $id))->withHeader('X-Request-Id', $id);
    }
}

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(StatusHandler::class, static fn (BindableContainer $services): StatusHandler => new StatusHandler($services->get(Environment::class)), singleton: true);
        $container->bind(RequestIdMiddleware::class, null, singleton: true);
    }

    public function boot(): void {}
}

$container = new Container();
Application::create(basePath: __DIR__, environment: Environment::Local, container: $container, providers: [new AppServiceProvider()])->boot();

$kernel = HttpKernel::fromContainer(
    container: $container,
    handler: StatusHandler::class,
    middleware: [RequestIdMiddleware::class],
);

$response = $kernel->handle(new ServerRequest('GET', '/'));
$id = $response->getHeaderLine('X-Request-Id');

assert(preg_match('/\A[0-9a-f]{16}\z/', $id) === 1);
assert(json_decode((string) $response->getBody(), true) === ['status' => 'ok', 'environment' => 'local', 'request' => $id]);
```

`bind(RequestIdMiddleware::class, null)` asks the container to build the class
itself; it needs no argument. The kernel composes the pipeline once, when it is
built: every request then goes through the same middleware objects, the first
of the list outermost. [Build the HTTP pipeline](../how-to/build-the-http-pipeline.md)
shows the order with several middleware and how errors reach the server.

## 5. Serve it

The entry script builds the application once and answers a request with it.
Save this as `app.php`:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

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
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Answers every request with the status of the application, as JSON. */
final class StatusHandler implements RequestHandlerInterface
{
    public function __construct(private readonly Environment $environment) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $status = ['status' => 'ok', 'environment' => $this->environment->value, 'request' => $request->getAttribute('requestId')];

        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($status, JSON_THROW_ON_ERROR)));
    }
}

/** Gives each request an identifier, and returns it in a response header. */
final class RequestIdMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $id = bin2hex(random_bytes(8));

        return $handler->handle($request->withAttribute('requestId', $id))->withHeader('X-Request-Id', $id);
    }
}

/** The services of this application. */
final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(StatusHandler::class, static fn (BindableContainer $services): StatusHandler => new StatusHandler($services->get(Environment::class)), singleton: true);
        $container->bind(RequestIdMiddleware::class, null, singleton: true);
    }

    public function boot(): void {}
}

$container = new Container();
$application = Application::create(
    basePath: __DIR__,
    environment: Environment::Local,
    container: $container,
    providers: [new AppServiceProvider()],
);
$application->boot();

$kernel = HttpKernel::fromContainer(
    container: $container,
    handler: StatusHandler::class,
    middleware: [RequestIdMiddleware::class],
);

$request = new ServerRequest($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
$response = $kernel->handle($request);

http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    header($name . ': ' . implode(', ', $values));
}
echo $response->getBody();
```

Start PHP's built-in server with the script as its router, and ask it for the
status from another terminal:

```bash
php -S 127.0.0.1:8000 app.php
curl -i http://127.0.0.1:8000/status
```

```text
HTTP/1.1 200 OK
Content-Type: application/json
X-Request-Id: f6d8f3b5550e183e

{"status":"ok","environment":"local","request":"f6d8f3b5550e183e"}
```

(The server adds headers of its own, such as `Date`; the identifier differs on
every request.) Run without the server, `php app.php` answers one `GET /`.

The built-in server is for development, and it boots the application for every
request, as PHP-FPM does. kariricode/runtime serves the same kernel on PHP-FPM,
and on FrankenPHP, RoadRunner and Swoole keeps it booted between requests; see
[Serve the application with kariricode/runtime](../how-to/serve-with-kariricode-runtime.md).

## What you built

A composition root: one script that creates the container, lists the
providers, boots them and builds the HTTP kernel from the container. Every
application of the kernel has that shape; a larger one lists more providers,
most of them shipped by the KaririCode components it uses, and a router as
its request handler.

## Next steps

- [Write a service provider](../how-to/write-a-service-provider.md): what
  `register()` and `boot()` may do, and what a failure looks like.
- [Choose the environment](../how-to/choose-the-environment.md): read
  `APP_ENV` instead of writing `Environment::Local`.
- [Test an application](../how-to/test-an-application.md): boot it and send
  it requests in a test.
- [Why mistakes stop the boot](../explanation/fail-at-boot.md): the design
  behind the errors you will meet.
