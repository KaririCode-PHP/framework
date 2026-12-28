<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\WebSocket;

use Closure;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\WebSocket\Contract\Connection;
use KaririCode\WebSocket\Contract\MessageHandler;
use KaririCode\WebSocket\Core\Message\Message;
use Override;
use Throwable;

// ── Integration: FlowMessageHandler ──────────────────────────────────
// A kariricode/websocket handler that runs a flow for each message.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves a FlowEdge as the message handler of kariricode/websocket 6
 * (ADR-023): onMessage() hands a WebSocketCall to the edge for each whole
 * message, and the encoder answers on the call's connection. reply()
 * builds the encoder a handler needs: the message `$message` builds for a
 * completed run, if any, and for a rejected one the failure message
 * kariricode/websocket writes for kariricode/exception's Failure,
 * {"error": {"code", "message", "errors"}}, with each error's field, code
 * and message (Specification ADR-001). The other events need nothing of a
 * flow: a stage that throws reaches the server, which answers or closes by
 * its family, and calls onError(), which does nothing here.
 *
 * Preconditions: the edge's decode closure takes a WebSocketCall.
 *
 * Thread-safety: immutable; the server calls it from its event loop, and
 * the edge holds no per-message state.
 *
 * Side effects: what the flow does, and the messages the encoder sends.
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
 * use KaririCode\Framework\Integration\WebSocket\FlowMessageHandler;
 * use KaririCode\Framework\Integration\WebSocket\WebSocketCall;
 * use KaririCode\WebSocket\Core\Connection\WebSocketConnection;
 * use KaririCode\WebSocket\Core\Handshake\HandshakeRequest;
 * use KaririCode\WebSocket\Core\Message\Message;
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
 * $handler = new FlowMessageHandler(new FlowEdge(
 *     flow: $flow,
 *     decode: static fn(WebSocketCall $call): array => json_decode($call->message->payload, true),
 *     encode: FlowMessageHandler::reply(static fn(FlowResult $result): Message
 *         => Message::text(json_encode($result->run?->state->data))),
 * ));
 * $connection = new WebSocketConnection('c1', '127.0.0.1:5000', new HandshakeRequest('/orders', []));
 * $handler->onMessage($connection, Message::text('{"quantity":1}'));
 *
 * assert(str_contains($connection->takeOutput(), '{"quantity":1,"total":990}'));
 * ```
 *
 * References: ADR-016, ADR-021, ADR-023; KaririCode Specification
 * ADR-001; RFC 6455 §7.
 *
 * @see https://github.com/KaririCode-PHP/websocket
 *
 * @api
 */
final readonly class FlowMessageHandler implements MessageHandler
{
    /** @param FlowEdge<WebSocketCall> $edge the flow, decoding the message and answering on the connection */
    public function __construct(
        public FlowEdge $edge,
    ) {}

    #[Override]
    public function onOpen(Connection $connection): void {}

    #[Override]
    public function onMessage(Connection $connection, Message $message): void
    {
        $this->edge->handle(new WebSocketCall(connection: $connection, message: $message));
    }

    #[Override]
    public function onClose(Connection $connection, int $code, string $reason): void {}

    #[Override]
    public function onError(Connection $connection, Throwable $error): void {}

    /**
     * The encoder of a message: sends what `$message` builds for a completed
     * run, unless it builds none, and the failure of a rejected one.
     *
     * @param Closure(FlowResult, WebSocketCall): ?Message $message
     *
     * @return Closure(FlowResult, WebSocketCall): null
     */
    public static function reply(Closure $message): Closure
    {
        return static function (FlowResult $result, WebSocketCall $call) use ($message): null {
            $answer = $result->isRejected() ? Message::failure(Failure::invalid($result)) : $message($result, $call);

            if ($answer !== null) {
                $call->connection->send($answer);
            }

            return null;
        };
    }
}
