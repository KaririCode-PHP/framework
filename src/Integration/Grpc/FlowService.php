<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Grpc;

use Closure;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\NotAGrpcResponseException;
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;
use Override;

// ── Integration: FlowService ─────────────────────────────────────────
// A kariricode/grpc service whose methods are flows behind FlowEdges.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves FlowEdges as the methods of a gRPC service of kariricode/grpc 6
 * (ADR-023): the server's registry finds the service by its name, and
 * handle() hands the call's GrpcRequest to the edge of its method, whose
 * encoder answers with the GrpcResponse. A method with no edge answers
 * UNIMPLEMENTED, as ServiceHandler asks. reply() builds the encoder a
 * method needs: the message the application encodes for a completed run,
 * and for a rejected one INVALID_ARGUMENT with a FieldViolation detail per
 * error, the status kariricode/grpc gives kariricode/exception's Failure
 * (Specification ADR-001). What a stage throws reaches the server, which
 * answers with the status of its family.
 *
 * Preconditions: each key of `$methods` is a method name of the service;
 * each edge's decode closure takes a GrpcRequest, and its encoder returns
 * a GrpcResponse; any other answer is the application's defect, 9372.
 *
 * Thread-safety: immutable; the edges hold no per-call state, so one
 * service serves every call of a worker.
 *
 * Side effects: what the flows do.
 *
 * Example:
 *
 *     $registry->register(new FlowService('shop.Orders', [
 *         'PlaceOrder' => new FlowEdge(
 *             flow: $placeOrder,
 *             decode: static fn(GrpcRequest $request): array => $codec->decode($request->message),
 *             encode: FlowService::reply(static fn(FlowResult $result): string => $codec->encode($result->run?->state->data)),
 *         ),
 *     ]));
 *
 * References: ADR-016, ADR-021, ADR-023; KaririCode Specification
 * ADR-001; gRPC status codes; Google AIP-193 (BadRequest).
 *
 * @see https://github.com/KaririCode-PHP/grpc
 *
 * @api
 */
final readonly class FlowService implements ServiceHandler
{
    /** @param array<string, FlowEdge<GrpcRequest>> $methods the edge of each method, by its name */
    public function __construct(
        private string $name,
        public array $methods,
    ) {}

    #[Override]
    public function serviceName(): string
    {
        return $this->name;
    }

    /** @throws NotAGrpcResponseException 9372 when the method's encoder answers with something other than a GrpcResponse */
    #[Override]
    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        $edge = $this->methods[$method] ?? null;

        return $edge === null ? GrpcResponse::error(Status::unimplemented()) : self::response($edge->handle($request));
    }

    /**
     * The encoder of a method: OK with the message `$message` encodes for a
     * completed run, INVALID_ARGUMENT with the errors of a rejected one.
     *
     * @param Closure(FlowResult, GrpcRequest): string $message the reply, encoded with the method's codec
     *
     * @return Closure(FlowResult, GrpcRequest): GrpcResponse
     */
    public static function reply(Closure $message): Closure
    {
        return static fn(FlowResult $result, GrpcRequest $request): GrpcResponse => $result->isRejected()
            ? GrpcResponse::error(Status::of(Failure::invalid($result)))
            : GrpcResponse::ok($message($result, $request));
    }

    /** @throws NotAGrpcResponseException 9372 for an answer that is no GrpcResponse */
    private static function response(mixed $answer): GrpcResponse
    {
        return $answer instanceof GrpcResponse ? $answer : throw NotAGrpcResponseException::fromEncoder(get_debug_type($answer));
    }
}
