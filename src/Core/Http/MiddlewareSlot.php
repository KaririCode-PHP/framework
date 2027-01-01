<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Http;

// ── Http: MiddlewareSlot ─────────────────────────────────────────────
// Where a middleware sits in the HTTP pipeline, outermost first.
// ─────────────────────────────────────────────────────────────────────

/**
 * The places of the HTTP pipeline, in the order a request crosses them,
 * so the middleware of several packages compose in one order whoever
 * lists them. The order follows what each layer needs from the layers
 * outside it: a request id before anything logs or traces; tracing and
 * metrics around everything else, so they see the final status; CORS
 * outside the error boundary, so a browser can read an error response;
 * the error boundary (RFC 9457 problem details) around every layer that
 * may throw; transport checks (client certificates, trailing slashes)
 * before rate limits; rate limits by client before authentication, so
 * credential guessing is throttled; the tenant after the identity it may
 * come from; the locale after the tenant whose default it may take;
 * authorization once identity and tenant are known; the application's
 * own middleware last, next to the handler.
 *
 * Preconditions: none.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Http\MiddlewareSlot;
 * use KaririCode\Framework\Core\Http\MiddlewareStack;
 *
 * $stack = MiddlewareStack::empty()
 *     ->with(MiddlewareSlot::Authentication, 'auth')
 *     ->with(MiddlewareSlot::Correlation, 'request-id');   // listed last, runs first
 *
 * assert($stack->ids() === ['request-id', 'auth']);
 * ```
 *
 * References: ADR-021; PHP-FIG PSR-15; RFC 9457 (problem details); W3C
 * Trace Context; WHATWG Fetch §3.2 (the CORS protocol); OWASP ASVS 5.0
 * V6.3.1 (credential stuffing and brute force).
 *
 * @see https://www.php-fig.org/psr/psr-15/
 *
 * @api
 */
enum MiddlewareSlot
{
    /**
     * The client behind the proxies, first (kariricode/http TrustedProxyMiddleware), and the request id every log line,
     * trace and error carries (kariricode/observability RequestIdMiddleware).
     */
    case Correlation;

    /** The span around the request (kariricode/observability TracingMiddleware). */
    case Tracing;

    /** Request counts and durations (kariricode/observability MetricsMiddleware). */
    case Metrics;

    /** CORS headers, on error responses too (kariricode/http CorsMiddleware). */
    case Cors;

    /** Exceptions become RFC 9457 responses (kariricode/http ProblemDetailsMiddleware, kariricode/rest-api RestProblemMiddleware). */
    case ErrorBoundary;

    /** Transport checks: client certificates, trailing slashes (kariricode/http). */
    case Transport;

    /** Rate limits by client, before credentials are checked (kariricode/rate-limiter RateLimitMiddleware). */
    case Throttle;

    /** The identity of the caller (kariricode/authenticator HttpAuthenticationMiddleware). */
    case Authentication;

    /** The tenant of the request (kariricode/tenancy TenantMiddleware). */
    case Tenancy;

    /** The locale of the response. */
    case Localization;

    /** Whether the identity may make the request. */
    case Authorization;

    /** Retries of one caller (kariricode/idempotency IdempotencyMiddleware), then the application's own, next to the handler. */
    case Application;
}
