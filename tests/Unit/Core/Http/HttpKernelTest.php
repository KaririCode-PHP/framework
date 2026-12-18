<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Http;

use KaririCode\Contract\Exception\NotFound;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Core\Http\MiddlewareHandler;
use KaririCode\Framework\Core\Http\MiddlewareSlot;
use KaririCode\Framework\Core\Http\MiddlewareStack;
use KaririCode\Framework\Tests\Support\ArrayContainer;
use KaririCode\Framework\Tests\Support\MissingService;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(HttpKernel::class)]
#[CoversClass(MiddlewareHandler::class)]
#[UsesClass(MiddlewareStack::class)]
final class HttpKernelTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $trace;

    #[\Override]
    protected function setUp(): void
    {
        $this->trace = new \ArrayObject();
    }

    #[Test]
    public function withoutMiddlewareTheHandlerAnswers(): void
    {
        $response = (new HttpKernel($this->handler()))->handle(new ServerRequest('GET', '/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['handler GET /health'], $this->trace->getArrayCopy());
    }

    #[Test]
    public function middlewareRunsOutermostFirstAroundTheHandler(): void
    {
        $kernel = new HttpKernel($this->handler(), [$this->middleware('cors'), $this->middleware('tenant')]);

        $response = $kernel->handle(new ServerRequest('GET', '/orders'));

        self::assertSame(['cors in', 'tenant in', 'handler GET /orders', 'tenant out', 'cors out'], $this->trace->getArrayCopy());
        self::assertSame('tenant, cors', $response->getHeaderLine('X-Layers'));
    }

    #[Test]
    public function middlewareGivenUnderKeysKeepsItsOrder(): void
    {
        /** @phpstan-ignore argument.type (keys where a list belongs is the point) */
        $kernel = new HttpKernel($this->handler(), ['outer' => $this->middleware('cors'), 'inner' => $this->middleware('tenant')]);

        $kernel->handle(new ServerRequest('GET', '/'));

        self::assertSame(['cors in', 'tenant in', 'handler GET /', 'tenant out', 'cors out'], $this->trace->getArrayCopy());
    }

    #[Test]
    public function aMiddlewareCanAnswerWithoutTheHandler(): void
    {
        $guard = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return new Response(401);
            }
        };

        $response = (new HttpKernel($this->handler(), [$this->middleware('cors'), $guard]))->handle(new ServerRequest('GET', '/admin'));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(['cors in', 'cors out'], $this->trace->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anExceptionReachesTheCallerUnchanged(): void
    {
        $missing = new class ('No route.') extends \RuntimeException implements NotFound {};
        $handler = new class ($missing) implements RequestHandlerInterface {
            public function __construct(private \Throwable $error) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->error;
            }
        };

        try {
            (new HttpKernel($handler, [$this->middleware('cors')]))->handle(new ServerRequest('GET', '/nowhere'));
            self::fail('The exception was swallowed.');
        } catch (\Throwable $error) {
            self::assertSame($missing, $error, 'the same exception, still a NotFound');
        }
    }

    #[Test]
    public function theSameKernelServesRequestAfterRequest(): void
    {
        $kernel = new HttpKernel($this->handler(), [$this->middleware('cors')]);

        $kernel->handle(new ServerRequest('GET', '/a'));
        $kernel->handle(new ServerRequest('POST', '/b'));

        self::assertSame(['cors in', 'handler GET /a', 'cors out', 'cors in', 'handler POST /b', 'cors out'], $this->trace->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatIsNoMiddlewareIsRefused(): void
    {
        try {
            /** @phpstan-ignore argument.type (the wrong entry is the point) */
            new HttpKernel($this->handler(), [$this->middleware('cors'), new \stdClass()]);
            self::fail('The entry was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::NotAMiddleware, $error->errorCode);
            self::assertSame('[FW_9321] The middleware "#2" is stdClass, not a PSR-15 MiddlewareInterface.', $error->getMessage());
        }
    }

    // ── From the container ───────────────────────────────────────────────

    #[Test]
    public function theContainerIsAskedOnceWhenTheKernelIsBuilt(): void
    {
        $container = new ArrayContainer();
        $container->bind('router', fn(): RequestHandlerInterface => $this->handler());
        $container->bind('cors', fn(): MiddlewareInterface => $this->middleware('cors'));
        $container->bind('tenant', fn(): MiddlewareInterface => $this->middleware('tenant'));

        $kernel = HttpKernel::fromContainer(container: $container, handler: 'router', middleware: ['cors', 'tenant']);
        $kernel->handle(new ServerRequest('GET', '/a'));
        $kernel->handle(new ServerRequest('GET', '/b'));

        self::assertSame(['bind router', 'bind cors', 'bind tenant', 'get router', 'get cors', 'get tenant'], $container->log);
        self::assertSame(
            ['cors in', 'tenant in', 'handler GET /a', 'tenant out', 'cors out', 'cors in', 'tenant in', 'handler GET /b', 'tenant out', 'cors out'],
            $this->trace->getArrayCopy(),
        );
    }

    #[Test]
    public function aStackOrdersTheMiddlewareByTheirSlots(): void
    {
        $container = new ArrayContainer();
        $container->bind('router', fn(): RequestHandlerInterface => $this->handler());

        foreach (['tenant', 'request-id', 'problems'] as $name) {
            $container->bind($name, fn(): MiddlewareInterface => $this->middleware($name));
        }

        $stack = MiddlewareStack::empty()
            ->with(MiddlewareSlot::Tenancy, 'tenant')
            ->with(MiddlewareSlot::Correlation, 'request-id')
            ->with(MiddlewareSlot::ErrorBoundary, 'problems');
        $response = HttpKernel::fromContainer(container: $container, handler: 'router', middleware: $stack)->handle(new ServerRequest('GET', '/orders'));

        self::assertSame(
            ['request-id in', 'problems in', 'tenant in', 'handler GET /orders', 'tenant out', 'problems out', 'request-id out'],
            $this->trace->getArrayCopy(),
        );
        self::assertSame('tenant, problems, request-id', $response->getHeaderLine('X-Layers'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHandlerOfTheWrongKindIsRefused(): void
    {
        $container = new ArrayContainer();
        $container->bind('router', static fn(): string => 'not a handler');

        try {
            HttpKernel::fromContainer(container: $container, handler: 'router');
            self::fail('The handler was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::NotARequestHandler, $error->errorCode);
            self::assertSame('[FW_9320] The request handler "router" is string, not a PSR-15 RequestHandlerInterface.', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMiddlewareOfTheWrongKindIsRefused(): void
    {
        $container = new ArrayContainer();
        $container->bind('router', fn(): RequestHandlerInterface => $this->handler());
        $container->bind('cors', fn(): RequestHandlerInterface => $this->handler());

        try {
            HttpKernel::fromContainer(container: $container, handler: 'router', middleware: ['cors']);
            self::fail('The middleware was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::NotAMiddleware, $error->errorCode);
            self::assertStringContainsString('The middleware "cors" is ', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServiceTheContainerCannotResolveIsReportedWithItsCause(): void
    {
        $container = new ArrayContainer();
        $container->bind('router', fn(): RequestHandlerInterface => $this->handler());
        $cause = new \LogicException('the policy file is missing');
        $container->bind('cors', static fn(): never => throw $cause);

        foreach (['handler' => ['missing', [], 'request handler', MissingService::class], 'middleware' => ['router', ['cors'], 'middleware', \LogicException::class]] as $case => [$handler, $middleware, $role, $previous]) {
            try {
                HttpKernel::fromContainer(container: $container, handler: $handler, middleware: $middleware);
                self::fail('Nothing was reported for the ' . $case);
            } catch (ConfigurationException $error) {
                self::assertSame(FrameworkCode::ServiceUnresolvable, $error->errorCode);
                self::assertStringStartsWith("[FW_9322] The {$role} ", $error->getMessage());
                self::assertInstanceOf($previous, $error->getPrevious());
                self::assertStringNotContainsString('policy', $error->getMessage());
            }
        }

        self::assertSame($cause, (static function () use ($container): ?\Throwable {
            try {
                HttpKernel::fromContainer(container: $container, handler: 'router', middleware: ['cors']);
            } catch (ConfigurationException $error) {
                return $error->getPrevious();
            }

            return null;
        })());
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function handler(): RequestHandlerInterface
    {
        return new readonly class ($this->trace) implements RequestHandlerInterface {
            /** @param \ArrayObject<int, string> $trace */
            public function __construct(private \ArrayObject $trace) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->trace->append('handler ' . $request->getMethod() . ' ' . $request->getUri()->getPath());

                return new Response(200);
            }
        };
    }

    private function middleware(string $name): MiddlewareInterface
    {
        return new readonly class ($this->trace, $name) implements MiddlewareInterface {
            /** @param \ArrayObject<int, string> $trace */
            public function __construct(private \ArrayObject $trace, private string $name) {}

            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $this->trace->append($this->name . ' in');
                $response = $handler->handle($request);
                $this->trace->append($this->name . ' out');
                $layers = $response->getHeaderLine('X-Layers');

                return $response->withHeader('X-Layers', $layers === '' ? $this->name : $layers . ', ' . $this->name);
            }
        };
    }
}
