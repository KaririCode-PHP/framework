<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Framework\Core\Application\RegistrationContainer;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Core\Http\MiddlewareHandler;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\InvalidEnvironmentException;
use KaririCode\Framework\Exception\ProviderException;
use KaririCode\Framework\Tests\Support\ArrayContainer;
use KaririCode\Framework\Tests\Support\ArrayEnvironment;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * An application assembled the way an entry script assembles one: an
 * environment read from a resolver, providers that bind a request handler
 * and middleware by id, a boot, and the HTTP kernel built from the
 * container, serving PSR-7 requests.
 */
#[CoversClass(Application::class)]
#[CoversClass(BootReport::class)]
#[CoversClass(RegistrationContainer::class)]
#[CoversClass(Environment::class)]
#[CoversClass(HttpKernel::class)]
#[CoversClass(MiddlewareHandler::class)]
final class ApplicationStackTest extends TestCase
{
    #[Test]
    public function aRequestGoesThroughTheMiddlewareTheProvidersBoundToTheirHandler(): void
    {
        $application = $this->application(new ArrayEnvironment(['APP_ENV' => 'staging']), self::routes(), self::http());
        $application->boot();
        $kernel = HttpKernel::fromContainer(container: $application->container, handler: 'router', middleware: ['request-id', 'security-headers']);

        $response = $kernel->handle(new ServerRequest('GET', '/status'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"environment":"staging","request":"req-1"}', (string) $response->getBody());
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('req-1', $response->getHeaderLine('X-Request-Id'));
        self::assertSame(404, $kernel->handle(new ServerRequest('GET', '/nowhere'))->getStatusCode());
    }

    #[Test]
    public function aProviderListedFirstReadsInBootWhatOneListedLaterBound(): void
    {
        $seen = new \ArrayObject();
        $reader = new class ($seen) implements ServiceProvider {
            private ?BindableContainer $container = null;

            /** @param \ArrayObject<int, mixed> $seen */
            public function __construct(private readonly \ArrayObject $seen) {}

            #[\Override]
            public function register(BindableContainer $container): void
            {
                $this->container = $container;
            }

            #[\Override]
            public function boot(): void
            {
                $this->seen->append($this->container?->get('router'));
            }
        };

        $application = $this->application(new ArrayEnvironment(), $reader, self::routes());
        $report = $application->boot();

        self::assertInstanceOf(RequestHandlerInterface::class, $seen[0] ?? null);
        self::assertSame(Environment::Production, $report->environment, 'APP_ENV unset');
        self::assertSame($report, $application->container->get(BootReport::class));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTypoInAppEnvStopsTheApplicationBeforeItIsBuilt(): void
    {
        $this->expectExceptionObject(InvalidEnvironmentException::fromVariable('APP_ENV'));

        $this->application(new ArrayEnvironment(['APP_ENV' => 'prod']), self::routes());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProviderThatResolvesWhileRegisteringLeavesNoKernelToBuild(): void
    {
        $eager = new class implements ServiceProvider {
            #[\Override]
            public function register(BindableContainer $container): void
            {
                $container->bind('cache', static fn(): string => 'built');
                $container->get('cache');
            }

            #[\Override]
            public function boot(): void {}
        };
        $application = $this->application(new ArrayEnvironment(['APP_ENV' => 'local']), $eager, self::routes());

        try {
            $application->boot();
            self::fail('The boot went on.');
        } catch (ProviderException $error) {
            self::assertInstanceOf(ConfigurationException::class, $error->getPrevious());
        }

        try {
            HttpKernel::fromContainer(container: $application->container, handler: 'router');
            self::fail('A kernel was built from a container whose boot failed.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::ServiceUnresolvable, $error->errorCode, 'the routes provider never registered');
        }
    }

    // ── The application's providers ──────────────────────────────────────

    private function application(ArrayEnvironment $variables, ServiceProvider ...$providers): Application
    {
        return Application::create(
            basePath: __DIR__,
            environment: Environment::fromResolver($variables),
            container: new ArrayContainer(),
            providers: array_values($providers),
        );
    }

    /** Binds the request handler: answers /status with the environment, anything else with 404. */
    private static function routes(): ServiceProvider
    {
        return new class implements ServiceProvider {
            #[\Override]
            public function register(BindableContainer $container): void
            {
                $container->bind('router', static function (BindableContainer $c): RequestHandlerInterface {
                    $environment = $c->get(Environment::class);
                    \assert($environment instanceof Environment);

                    return new readonly class ($environment) implements RequestHandlerInterface {
                        public function __construct(private Environment $environment) {}

                        #[\Override]
                        public function handle(ServerRequestInterface $request): ResponseInterface
                        {
                            if ($request->getUri()->getPath() !== '/status') {
                                return new Response(404);
                            }

                            $body = json_encode(['environment' => $this->environment->value, 'request' => $request->getAttribute('request-id')], JSON_THROW_ON_ERROR);

                            return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString($body));
                        }
                    };
                }, singleton: true);
            }

            #[\Override]
            public function boot(): void {}
        };
    }

    /** Binds two middleware by id: a request id and the security headers. */
    private static function http(): ServiceProvider
    {
        return new class implements ServiceProvider {
            #[\Override]
            public function register(BindableContainer $container): void
            {
                $container->bind('request-id', static fn(): MiddlewareInterface => new class implements MiddlewareInterface {
                    #[\Override]
                    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                    {
                        return $handler->handle($request->withAttribute('request-id', 'req-1'))->withHeader('X-Request-Id', 'req-1');
                    }
                }, singleton: true);
                $container->bind('security-headers', static fn(): MiddlewareInterface => new class implements MiddlewareInterface {
                    #[\Override]
                    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
                    {
                        return $handler->handle($request)->withHeader('X-Content-Type-Options', 'nosniff');
                    }
                }, singleton: true);
            }

            #[\Override]
            public function boot(): void {}
        };
    }
}
