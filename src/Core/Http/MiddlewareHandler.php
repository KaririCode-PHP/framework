<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Http: MiddlewareHandler ──────────────────────────────────────────
// One layer of the pipeline: a middleware and what comes after it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Presents a middleware and the handler after it as one PSR-15 request
 * handler, so HttpKernel can compose the whole pipeline once, at
 * construction, as nested immutable layers. Each request walks the same
 * objects; nothing is resolved or rebuilt per request.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; the middleware decides whether it is safe to
 * share across requests, as PSR-15 middleware is expected to be.
 *
 * Side effects: whatever the middleware and the next handler do.
 *
 * Example:
 *
 *     $layer = new MiddlewareHandler(new CorsMiddleware($policy), $router);
 *     $response = $layer->handle($request); // CORS, then the router
 *
 * References: ADR-006; PHP-FIG PSR-15, "HTTP Server Request Handlers".
 *
 * @internal
 */
final readonly class MiddlewareHandler implements RequestHandlerInterface
{
    public function __construct(
        private MiddlewareInterface $middleware,
        private RequestHandlerInterface $next,
    ) {}

    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->middleware->process($request, $this->next);
    }
}
