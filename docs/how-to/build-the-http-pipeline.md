# How to build the HTTP pipeline

Put PSR-15 middleware in front of a request handler in the order you need,
build the kernel from objects or from the container, see which mistakes stop
it before the first request, and turn the exceptions of the pipeline into
responses before the runtime answers 500. The kernel itself is a PSR-15
`RequestHandlerInterface`, so anything that serves PSR-15 serves it.

## Order the middleware

`HttpKernel` takes the request handler and a list of middleware, outermost
first. A request goes through the list from the first to the last and reaches
the handler; the response comes back through the list in the opposite order:

```php
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Records its name on the way in, in a request attribute, and on the way out, in a header. */
final readonly class Trace implements MiddlewareInterface
{
    public function __construct(private string $name) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $request = $request->withAttribute('in', [...$request->getAttribute('in', []), $this->name]);

        return $handler->handle($request)->withAddedHeader('X-Out', $this->name);
    }
}

final class Echoes implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, '', ['X-In' => implode(',', $request->getAttribute('in'))]);
    }
}

$kernel = new HttpKernel(new Echoes(), [new Trace('cors'), new Trace('session'), new Trace('auth')]);
$response = $kernel->handle(new ServerRequest('GET', '/'));

assert($response->getHeaderLine('X-In') === 'cors,session,auth');    // in: first to last
assert($response->getHeaderLine('X-Out') === 'auth, session, cors'); // out: last to first
```

Put first what must see every request and every response: CORS, so that even
an error answer carries its headers, then sessions and authentication, then
what needs an authenticated user.

## Order them by slot

When the middleware come from several packages, let `MiddlewareStack` keep
the order: each middleware goes in its `MiddlewareSlot`, and the stack gives
the ids back in the order of the slots, whatever order they were added in
([ADR-021](../adr/ADR-021-the-ecosystem-integration.md)):

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Core\Http\MiddlewareSlot;
use KaririCode\Framework\Core\Http\MiddlewareStack;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Adds its name to the request on the way in. */
final readonly class Layer implements MiddlewareInterface
{
    public function __construct(private string $name) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request->withAttribute('in', [...$request->getAttribute('in', []), $this->name]));
    }
}

final class Answer implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, '', ['X-In' => implode(',', $request->getAttribute('in'))]);
    }
}

$container = new Container();
$container->bind('handler', static fn(): Answer => new Answer(), singleton: true);

foreach (['tenant', 'problems', 'request-id', 'cors'] as $name) {
    $container->bind($name, static fn(): Layer => new Layer($name), singleton: true);
}

$stack = MiddlewareStack::empty()
    ->with(MiddlewareSlot::Tenancy, 'tenant')
    ->with(MiddlewareSlot::ErrorBoundary, 'problems')
    ->with(MiddlewareSlot::Correlation, 'request-id')
    ->with(MiddlewareSlot::Cors, 'cors');
$kernel = HttpKernel::fromContainer(container: $container, handler: 'handler', middleware: $stack);

assert($kernel->handle(new ServerRequest('GET', '/'))->getHeaderLine('X-In') === 'request-id,cors,problems,tenant');
```

The slots, outermost first, are `Correlation`, `Tracing`, `Metrics`,
`Cors`, `ErrorBoundary`, `Transport`, `Throttle`, `Authentication`,
`Tenancy`, `Localization`, `Authorization` and `Application`. The README's
table names the middleware of each package that goes in each slot and why.
A middleware added twice is refused with 9323.

## Build it from the container

`HttpKernel::fromContainer()` takes service identifiers instead of objects and
resolves each of them once, when the kernel is built. Every request then goes
through the same objects, so a middleware that is not a singleton is still
built once:

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Ok implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200);
    }
}

final class SecurityHeaders implements MiddlewareInterface
{
    public static int $built = 0;

    public function __construct()
    {
        self::$built++;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('X-Content-Type-Options', 'nosniff');
    }
}

$container = new Container();
$container->bind('router', Ok::class);
$container->bind('security-headers', SecurityHeaders::class);   // not a singleton

$kernel = HttpKernel::fromContainer(container: $container, handler: 'router', middleware: ['security-headers']);

$kernel->handle(new ServerRequest('GET', '/a'));
$response = $kernel->handle(new ServerRequest('GET', '/b'));

assert($response->getHeaderLine('X-Content-Type-Options') === 'nosniff');
assert(SecurityHeaders::$built === 1);   // built with the kernel, not per request
```

In an application, build the kernel after `$application->boot()`, from
`$application->container`, so that every provider has bound what the kernel
resolves. A middleware must therefore hold no state of one request: on a
runtime that keeps the process, the next request meets the same object.

## Let mistakes stop the boot

Because the kernel resolves everything when it is built, a wrong identifier or
a service of the wrong kind fails at boot, with a code, instead of at the first
request that needs it:

```php
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Exception\ConfigurationException;

$container = new Container();
$container->instance('not-a-handler', new stdClass());

$failure = static function (callable $build): ?ConfigurationException {
    try {
        $build();
    } catch (ConfigurationException $exception) {
        return $exception;
    }

    return null;
};

assert($failure(static fn () => HttpKernel::fromContainer(container: $container, handler: 'not-a-handler'))?->getCode() === 9320);
assert($failure(static fn () => HttpKernel::fromContainer(container: $container, handler: 'router'))?->getCode() === 9322);   // unknown id

$unknown = $failure(static fn () => HttpKernel::fromContainer(container: $container, handler: 'router'));

assert($unknown?->getPrevious() !== null);   // the container's own error, kept
```

| Code | When |
| --- | --- |
| 9320 | the handler is not a `RequestHandlerInterface` |
| 9321 | a middleware is not a `MiddlewareInterface` |
| 9322 | the container cannot resolve an identifier; its exception is the previous one |

## Turn exceptions into responses

The kernel lets every exception of the pipeline through unchanged. With
kariricode/runtime as the server, an exception that reaches it is logged and
answered with a generic 500. An exception that means something else to the
client, such as "not found", should be answered before that, by a middleware
placed in front of everything that may throw (after CORS, so that its
responses carry the CORS headers too). kariricode/contract gives every
exception of the ecosystem a family, so the middleware needs no knowledge of
each component:

```php
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Answers the families of kariricode/contract a client can act on; lets the rest reach the runtime. */
final class ClientErrors implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (NotFound) {
            return new Response(404, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString('{"error":"Not Found"}'));
        } catch (Validation) {
            return new Response(422, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString('{"error":"Unprocessable Content"}'));
        } catch (Protocol) {
            return new Response(400, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString('{"error":"Bad Request"}'));
        }
    }
}

final class OrderNotFound extends OutOfBoundsException implements NotFound {}

final class Orders implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new OrderNotFound('No order 42.');
    }
}

$kernel = new HttpKernel(new Orders(), [new ClientErrors()]);

assert($kernel->handle(new ServerRequest('GET', '/orders/42'))->getStatusCode() === 404);

// Without the middleware, the exception reaches the caller as it was thrown.
try {
    (new HttpKernel(new Orders()))->handle(new ServerRequest('GET', '/orders/42'));
    assert(false, 'the kernel must not swallow exceptions');
} catch (OrderNotFound $exception) {
    assert($exception->getMessage() === 'No order 42.');
}
```

The responses carry no detail of the exception: its message may name a value
the client should not see. Configuration, container and runtime failures stay
500, and the runtime logs them; kariricode/contract's documentation of each
family gives the status it maps to.

## Related

- [ADR-006](../adr/ADR-006-http-kernel.md): why the pipeline is composed once
  and exceptions pass through.
- [Serve the application with kariricode/runtime](serve-with-kariricode-runtime.md):
  the server in front of the kernel.
- [PSR-15](https://www.php-fig.org/psr/psr-15/): request handlers and
  middleware.
