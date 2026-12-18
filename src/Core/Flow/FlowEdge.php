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
 * FlowResult into the protocol's answer (ADR-016). A gRPC service method,
 * a GraphQL resolver or a console command calls handle() with its own
 * request, so the business logic is the same on every protocol (ARFA 1.3
 * P4); the request routes there through kariricode/router's normalizers,
 * one for each protocol package. handleAsync() serves the same edge on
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
 * stages do; observe runs once per call, after the flow and before the
 * encoder, on the loop when the call is handleAsync().
 *
 * Example:
 *
 *     $edge = new FlowEdge(
 *         flow: $signUpFlow,
 *         decode: static fn(array $arguments): mixed => $arguments['input'],
 *         encode: static fn(FlowResult $result): array => $result->isRejected()
 *             ? ['errors' => $result->errors]
 *             : ['user' => $result->run?->state->data],
 *         observe: static fn(FlowResult $result): mixed => $meter->record('flow.duration', $result->run?->durationMs() ?? 0.0),
 *     );
 *     $resolvers = ['signUp' => $edge->handle(...)]; // a GraphQL mutation
 *
 * References: ADR-015, ADR-016, ADR-018, ADR-022; ARFA 1.3 §3.3, §4.3.2,
 * §6.2, §6.3, §7 and P4.
 *
 * @template TRequest the protocol's native request, as decode reads it
 *
 * @api
 */
final readonly class FlowEdge
{
    /**
     * @param Closure(TRequest): mixed                          $decode   the input of the flow, from the native request
     * @param Closure(FlowResult, TRequest): mixed              $encode   the protocol's answer for what the flow made of it
     * @param (Closure(TRequest): array<array-key, mixed>)|null $metadata correlation ids for the state
     * @param (Closure(FlowResult, TRequest): mixed)|null       $observe  exports the run, once per call
     */
    public function __construct(
        public Flow $flow,
        public Closure $decode,
        public Closure $encode,
        public ?Closure $metadata = null,
        public ?Closure $observe = null,
    ) {}

    /**
     * Decodes the request, runs the flow, lets observe export the run, and returns what encode answers.
     *
     * @param TRequest $request
     */
    public function handle(mixed $request): mixed
    {
        $metadata = $this->metadata === null ? [] : ($this->metadata)($request);

        return $this->answer(result: $this->flow->run(input: ($this->decode)($request), metadata: $metadata), request: $request);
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

        return $result->then(fn(FlowResult $result): mixed => $this->answer(result: $result, request: $request));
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
