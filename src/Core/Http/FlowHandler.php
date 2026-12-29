<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Http;

use Closure;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

// ── Http: FlowHandler ────────────────────────────────────────────────
// An ARFA flow behind PSR-15: decode the request, run the flow, encode
// what came out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves one route with a Flow, which makes ARFA 1.3 §3.3 complete over
 * HTTP: the decode closure turns the request into the input the flow
 * prepares (step 1), the flow prepares it, turns it into state, runs the
 * pipeline and adapts (steps 2 to 10), and the encode closure turns the
 * FlowResult into the response: the state of a completed input (step 11) or
 * a 422 with the errors of a rejected one (step 13). The metadata closure,
 * when given, takes correlation ids from the request into the state, and
 * the observe closure exports what the run measured, once per request,
 * before the encoder (ADR-016); the observeFailure closure exports a run
 * that threw, whose exception still reaches the caller (ADR-024). The
 * closures carry the protocol, so the flow stays the same one a CLI or a
 * queue worker runs through FlowEdge (P4), and the kernel needs no PSR-17
 * factory: the encoder brings its own.
 * Every request runs the flow the handler was built with. FlowResult::$next
 * reaches the encoder and dies with the request, because carrying an
 * adaptation into the next request is cross-request adaptation, which ARFA
 * 1.3 keeps for level 3 (§6.4).
 *
 * Preconditions: decode returns what the flow's preparation accepts;
 * encode returns a ResponseInterface, or PHP raises a TypeError at the
 * return of handle(); metadata returns the array Flow::run() accepts.
 *
 * Thread-safety: immutable; the handler holds no per-request state, so
 * one instance serves every request of a worker.
 *
 * Side effects: whatever the closures, the preparation phases and the
 * stages do.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Http\FlowHandler;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 * $http = new HttpFactory();
 * $handler = new FlowHandler(
 *     flow: $flow,
 *     decode: static fn(ServerRequestInterface $request): array => $request->getParsedBody(),
 *     encode: static fn(FlowResult $result): ResponseInterface
 *         => $http->createResponse($result->isRejected() ? 422 : 201),
 * );
 * $request = $http->createServerRequest('POST', '/orders')->withParsedBody(['quantity' => 0]);
 *
 * assert($handler->handle($request)->getStatusCode() === 422);
 * ```
 *
 * References: ADR-015, ADR-024; ARFA 1.3 §3.3, §6.4 and P4; PHP-FIG PSR-15,
 * "HTTP Server Request Handlers"; RFC 9110 §15.5.21 (422).
 *
 * @api
 */
final readonly class FlowHandler implements RequestHandlerInterface
{
    /**
     * @param Closure(ServerRequestInterface): mixed                          $decode         the input of the flow, from the request
     * @param Closure(FlowResult, ServerRequestInterface): ResponseInterface  $encode         the response for what the flow made of it
     * @param (Closure(ServerRequestInterface): array<array-key, mixed>)|null $metadata       correlation ids for the state
     * @param (Closure(FlowResult, ServerRequestInterface): mixed)|null       $observe        exports a run that returned, once per request
     * @param (Closure(Throwable, ServerRequestInterface): mixed)|null        $observeFailure exports a run that threw, once per request; what it throws is dropped for the failure of the run
     */
    public function __construct(
        public Flow $flow,
        public Closure $decode,
        public Closure $encode,
        public ?Closure $metadata = null,
        public ?Closure $observe = null,
        public ?Closure $observeFailure = null,
    ) {}

    /**
     * @throws FlowConfigurationException 9330 for metadata the state refuses
     * @throws FlowException 9332, 9343, 9344 or 9350, as the flow raises them
     * @throws \Exception what a preparation phase threw, or what a stage refused when the strategy halts (ADR-026), as it was thrown
     */
    #[\Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $metadata = $this->metadata === null ? [] : ($this->metadata)($request);
        $result = $this->run(input: ($this->decode)($request), metadata: $metadata, request: $request);

        if ($this->observe !== null) {
            ($this->observe)($result, $request);
        }

        return ($this->encode)($result, $request);
    }

    // ── Run ──────────────────────────────────────────────────────────────

    /** @param array<array-key, mixed> $metadata */
    private function run(mixed $input, array $metadata, ServerRequestInterface $request): FlowResult
    {
        try {
            return $this->flow->run(input: $input, metadata: $metadata);
        } catch (Throwable $error) {
            $this->reportFailure($error, $request);

            throw $error;
        }
    }

    private function reportFailure(Throwable $error, ServerRequestInterface $request): void
    {
        if ($this->observeFailure !== null) {
            try {
                ($this->observeFailure)($error, $request);
            } catch (Throwable) {
                // The caller must receive the failure of the run, never the telemetry's.
            }
        }
    }
}
