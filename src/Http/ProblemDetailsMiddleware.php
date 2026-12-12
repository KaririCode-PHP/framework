<?php

declare(strict_types=1);

namespace KaririCode\Framework\Http;

use Closure;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

// ── Http: ProblemDetailsMiddleware ───────────────────────────────────
// Every exception of the pipeline as an RFC 9457 response, with the
// status its kariricode/contract family names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Answers an exception from the rest of the pipeline with an
 * `application/problem+json` response (RFC 9457) whose status is the one
 * the exception's kariricode/contract family names: Validation 422,
 * NotFound 404, Protocol 400, an open circuit that knows its delay 503
 * with Retry-After, and 500 for Configuration, ContainerFailure, Runtime
 * and any other Throwable. A 4xx carries the exception's message as its
 * detail, since those families describe what the caller can correct and
 * their messages never repeat the rejected value (Spec E-047). A 5xx
 * carries a generic detail, unless the application runs in debug, so
 * internal messages never reach the client (OWASP ASVS 5.0 V16.5.1,
 * CWE-209); the report closure, when given, receives each 5xx exception
 * first, so the application logs it where it logs.
 *
 * Preconditions: placed outermost in the kernel's middleware, so it also
 * answers what other middleware throws; the factories make PSR-7
 * responses and streams (nyholm/psr7's Psr17Factory is both); `$debug` is
 * the environment's isDebug().
 *
 * Thread-safety: immutable; it holds no per-request state.
 *
 * Side effects: the report closure's, for a 5xx.
 *
 * Example:
 *
 *     $factory = new Psr17Factory();
 *     $kernel = new HttpKernel($handler, [
 *         new ProblemDetailsMiddleware(responses: $factory, streams: $factory, debug: $environment->isDebug(), report: $logError),
 *         $cors,
 *     ]);
 *
 * References: ADR-016; RFC 9457 §3 and §4.2.1 (about:blank); RFC 9110
 * §10.2.3 (Retry-After) and §15; kariricode/contract Exception families;
 * OWASP ASVS 5.0 V16.5.1; CWE-209.
 *
 * @experimental
 */
final readonly class ProblemDetailsMiddleware implements MiddlewareInterface
{
    private const string GENERIC_DETAIL = 'The server could not complete the request.';

    /** The reason phrases of RFC 9110 §15 for the statuses this middleware answers. */
    private const array TITLES = [
        400 => 'Bad Request',
        404 => 'Not Found',
        422 => 'Unprocessable Content',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable',
    ];

    /** @param (Closure(Throwable): void)|null $report receives each exception answered with a 5xx */
    public function __construct(
        public ResponseFactoryInterface $responses,
        public StreamFactoryInterface $streams,
        public bool $debug = false,
        public ?Closure $report = null,
    ) {}

    #[\Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $error) {
            return $this->problem($error);
        }
    }

    // ── Problem ──────────────────────────────────────────────────────────

    private function problem(Throwable $error): ResponseInterface
    {
        $status = self::status($error);
        $title = self::TITLES[$status];

        if ($status >= 500 && $this->report !== null) {
            ($this->report)($error);
        }

        $detail = $status < 500 || $this->debug ? $error->getMessage() : self::GENERIC_DETAIL;
        $body = json_encode(
            ['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $response = $this->responses->createResponse($status, $title)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withBody($this->streams->createStream($body));
        $delay = $status === 503 && $error instanceof CallNotPermittedException ? $error->retryAfterSeconds : null;

        return $delay === null ? $response : $response->withHeader('Retry-After', (string) $delay);
    }

    /** The status the exception's kariricode/contract family names; 500 for anything else. */
    private static function status(Throwable $error): int
    {
        return match (true) {
            $error instanceof Validation => 422,
            $error instanceof NotFound => 404,
            $error instanceof Protocol => 400,
            $error instanceof CallNotPermittedException && $error->retryAfterSeconds !== null => 503,
            default => 500,
        };
    }
}
