<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Http;

use Closure;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\NotAMiddlewareException;
use KaririCode\Framework\Exception\NotARequestHandlerException;
use KaririCode\Framework\Exception\ServiceUnresolvableException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Http: HttpKernel ─────────────────────────────────────────────────
// The HTTP entry point: a PSR-15 handler running the middleware
// pipeline in front of the application's request handler.
// ─────────────────────────────────────────────────────────────────────

/**
 * Runs each request through the middleware, outermost first, and then
 * the request handler at the end (kariricode/http's RouterRequestHandler,
 * for example). The pipeline is composed once, when the kernel is built,
 * so every request walks the same objects; fromContainer() resolves the
 * handler and the middleware once, at boot, and refuses a service of the
 * wrong kind before the first request. Exceptions from the pipeline reach
 * the caller unchanged, with their kariricode/contract family, so the
 * runtime or an error middleware can answer a NotFound with 404 instead
 * of 500. It is a RequestHandlerInterface, so kariricode/runtime serves
 * it on FrankenPHP, RoadRunner, Swoole or PHP-FPM as it is.
 *
 * Preconditions: the middleware list is a list of MiddlewareInterface.
 *
 * Thread-safety: immutable; requests run one at a time per process under
 * kariricode/runtime, and the kernel holds no per-request state.
 *
 * Side effects: whatever the middleware and the handler do.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Http\HttpKernel;
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\MiddlewareInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $http = new HttpFactory();
 * $orders = new class($http) implements RequestHandlerInterface {
 *     public function __construct(private HttpFactory $http) {}
 *
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return $this->http->createResponse(200);
 *     }
 * };
 * $stamp = new class implements MiddlewareInterface {
 *     public function process(
 *         ServerRequestInterface $request,
 *         RequestHandlerInterface $next,
 *     ): ResponseInterface {
 *         return $next->handle($request)->withHeader('X-Shop', 'kariri');
 *     }
 * };
 * $kernel = new HttpKernel($orders, [$stamp]);
 * $response = $kernel->handle($http->createServerRequest('GET', '/orders'));
 *
 * assert($response->getStatusCode() === 200 && $response->getHeaderLine('X-Shop') === 'kariri');
 * ```
 *
 * References: ADR-006; ADR-021 (middleware slots); PHP-FIG PSR-15, "HTTP Server Request Handlers";
 * kariricode/runtime ADR-004 (framework integration boundary).
 *
 * @api
 */
final readonly class HttpKernel implements RequestHandlerInterface
{
    private RequestHandlerInterface $pipeline;

    /**
     * @param list<MiddlewareInterface> $middleware outermost first
     *
     * @throws ConfigurationException 9321 for an entry that is no middleware
     */
    public function __construct(RequestHandlerInterface $handler, array $middleware = [])
    {
        $layers = self::layers($middleware);

        foreach (array_reverse($layers) as $layer) {
            $handler = new MiddlewareHandler($layer, $handler);
        }

        $this->pipeline = $handler;
    }

    /**
     * Resolves the handler and the middleware from the container now, once.
     *
     * @param list<string>|MiddlewareStack $middleware service ids, outermost first, or a stack that orders them by slot
     *
     * @throws ConfigurationException 9320 or 9321 for a service of the wrong kind, 9322 when the container cannot resolve one
     */
    public static function fromContainer(BindableContainer $container, string $handler, array|MiddlewareStack $middleware = []): self
    {
        $resolved = self::handler($handler, self::service(container: $container, id: $handler, unresolvable: ServiceUnresolvableException::requestHandler(...)));
        $layers = array_map(
            static fn(string $id): MiddlewareInterface => self::middleware($id, self::service(container: $container, id: $id, unresolvable: ServiceUnresolvableException::middleware(...))),
            $middleware instanceof MiddlewareStack ? $middleware->ids() : $middleware,
        );

        return new self($resolved, $layers);
    }

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->pipeline->handle($request);
    }

    // ── Assembly ─────────────────────────────────────────────────────────

    /**
     * @param array<mixed> $middleware
     *
     * @return list<MiddlewareInterface>
     */
    private static function layers(array $middleware): array
    {
        $entries = array_values($middleware);

        return array_map(
            static fn(int $position): MiddlewareInterface => self::middleware('#' . ($position + 1), $entries[$position]),
            array_keys($entries),
        );
    }

    /** @throws ConfigurationException 9320 */
    private static function handler(string $id, mixed $service): RequestHandlerInterface
    {
        return $service instanceof RequestHandlerInterface ? $service : throw NotARequestHandlerException::resolvedTo($id, get_debug_type($service));
    }

    /** @throws ConfigurationException 9321 */
    private static function middleware(string $id, mixed $service): MiddlewareInterface
    {
        return $service instanceof MiddlewareInterface ? $service : throw NotAMiddlewareException::resolvedTo($id, get_debug_type($service));
    }

    /**
     * @param Closure(string, \Throwable): ServiceUnresolvableException $unresolvable the rule of the service's role
     *
     * @throws ServiceUnresolvableException 9322
     */
    private static function service(BindableContainer $container, string $id, Closure $unresolvable): mixed
    {
        try {
            return $container->get($id);
        } catch (\Throwable $error) {
            throw $unresolvable($id, $error);
        }
    }
}
