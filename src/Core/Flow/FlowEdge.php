<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Flow;

use Closure;
use KaririCode\Contract\Async\Promise;
use KaririCode\Contract\Async\PromiseFactory;
use Throwable;

// ── Flow: FlowEdge ───────────────────────────────────────────────────
// An ARFA flow behind any protocol: decode the native request, run the
// flow, report the run, encode what came out.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves a Flow on any protocol, the way FlowHandler serves one on PSR-15:
 * the decode closure turns the protocol's native request into the input
 * the flow prepares, the flow runs, the observe closure, when given,
 * exports what the run measured, and the encode closure turns the
 * FlowResult into the protocol's answer (ADR-016). A run that throws has no
 * FlowResult, so observe does not run: the observeFailure closure, when
 * given, exports the failure, and the exception reaches the caller
 * unchanged (ADR-024). A gRPC service method, a GraphQL resolver or a
 * console command calls handle() with its own request, so the business
 * logic is the same on every protocol (ARFA 1.3 P4); the request routes
 * there through kariricode/router's normalizers, one for each protocol
 * package. handleAsync() serves the same edge on
 * an event loop: the flow runs on promises (Flow::runAsync()), and observe
 * and encode run once its result settles (ADR-018).
 *
 * Preconditions: decode returns what the flow's preparation accepts;
 * metadata returns the array Flow::run() accepts; encode returns what the
 * protocol answers with, unchecked here.
 *
 * Thread-safety: immutable; the edge holds no per-request state, so one
 * instance serves every request of a worker. Every request runs the flow
 * the edge was built with (ARFA 1.3 §6.4 keeps cross-request adaptation
 * for level 3).
 *
 * Side effects: whatever the closures, the preparation phases and the
 * stages do; observe runs once per run that returns, after the flow and
 * before the encoder, and observeFailure once per run that throws, on the
 * loop when the call is handleAsync().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowEdge;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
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
 * $edge = new FlowEdge(
 *     flow: $flow,
 *     decode: static fn(string $body): array => json_decode($body, true),
 *     encode: static fn(FlowResult $result): string => json_encode(
 *         $result->isRejected() ? ['errors' => count($result->errors)] : $result->run?->state->data,
 *     ),
 * );
 *
 * assert($edge->handle('{"quantity":1}') === '{"quantity":1,"total":990}');
 * assert($edge->handle('{"quantity":0}') === '{"errors":1}');
 * ```
 *
 * References: ADR-015, ADR-016, ADR-018, ADR-022, ADR-024; ARFA 1.3 §3.3,
 * §4.3.2, §6.2, §6.3, §7 and P4.
 *
 * @template TRequest the protocol's native request, as decode reads it
 *
 * @api
 */
final readonly class FlowEdge
{
    /**
     * @param Closure(TRequest): mixed                          $decode         the input of the flow, from the native request
     * @param Closure(FlowResult, TRequest): mixed              $encode         the protocol's answer for what the flow made of it
     * @param (Closure(TRequest): array<array-key, mixed>)|null $metadata       correlation ids for the state
     * @param (Closure(FlowResult, TRequest): mixed)|null       $observe        exports a run that returned, once per call
     * @param (Closure(Throwable, TRequest): mixed)|null        $observeFailure exports a run that threw, once per call; what it throws is dropped for the failure of the run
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
     * Decodes the request, runs the flow, lets observe export the run, and
     * returns what encode answers. What the flow throws reaches the caller
     * unchanged, after observeFailure.
     *
     * @param TRequest $request
     */
    public function handle(mixed $request): mixed
    {
        $metadata = $this->metadata === null ? [] : ($this->metadata)($request);

        return $this->answer(result: $this->run(input: ($this->decode)($request), metadata: $metadata, request: $request), request: $request);
    }

    /**
     * Does what handle() does, on promises: it decodes the request at
     * once, runs the flow on the loop of `$promises`, and once the result
     * settles lets observe export the run and fulfills with what encode
     * answers, adopted when it is a promise. It never throws: the promise
     * rejects with whatever handle() would throw.
     *
     * @param TRequest $request
     *
     * @return Promise<mixed>
     */
    public function handleAsync(mixed $request, PromiseFactory $promises): Promise
    {
        try {
            $metadata = $this->metadata === null ? [] : ($this->metadata)($request);
            $result = $this->flow->runAsync(input: ($this->decode)($request), promises: $promises, metadata: $metadata);
        } catch (Throwable $error) {
            return $promises->rejected($error);
        }

        return $result->then(
            fn(FlowResult $result): mixed => $this->answer(result: $result, request: $request),
            function (Throwable $error) use ($request): never {
                $this->reportFailure($error, $request);

                throw $error;
            },
        );
    }

    // ── Run ──────────────────────────────────────────────────────────────

    /**
     * @param array<array-key, mixed> $metadata
     * @param TRequest                $request
     */
    private function run(mixed $input, array $metadata, mixed $request): FlowResult
    {
        try {
            return $this->flow->run(input: $input, metadata: $metadata);
        } catch (Throwable $error) {
            $this->reportFailure($error, $request);

            throw $error;
        }
    }

    /** @param TRequest $request */
    private function reportFailure(Throwable $error, mixed $request): void
    {
        if ($this->observeFailure !== null) {
            try {
                ($this->observeFailure)($error, $request);
            } catch (Throwable) {
                // The caller must receive the failure of the run, never the telemetry's.
            }
        }
    }

    // ── Answer ───────────────────────────────────────────────────────────

    /** @param TRequest $request */
    private function answer(FlowResult $result, mixed $request): mixed
    {
        if ($this->observe !== null) {
            ($this->observe)($result, $request);
        }

        return ($this->encode)($result, $request);
    }
}
