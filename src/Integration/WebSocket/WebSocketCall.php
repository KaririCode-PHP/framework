<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\WebSocket;

use KaririCode\WebSocket\Contract\Connection;
use KaririCode\WebSocket\Core\Message\Message;

// ── Integration: WebSocketCall ───────────────────────────────────────
// What a FlowMessageHandler hands its FlowEdge: one whole message.
// ─────────────────────────────────────────────────────────────────────

/**
 * What FlowMessageHandler hands to its FlowEdge for one whole message of
 * kariricode/websocket: the connection it came on, which the encoder
 * answers on, and the message. The edge's decode closure reads the flow's
 * input from the message (ADR-016, ADR-023).
 *
 * Preconditions: the server assembled the message from its frames.
 *
 * Thread-safety: immutable; one call per message, on the server's loop.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Integration\WebSocket\WebSocketCall;
 * use KaririCode\WebSocket\Core\Connection\WebSocketConnection;
 * use KaririCode\WebSocket\Core\Handshake\HandshakeRequest;
 * use KaririCode\WebSocket\Core\Message\Message;
 *
 * $connection = new WebSocketConnection('c1', '127.0.0.1:5000', new HandshakeRequest('/orders', []));
 * $call = new WebSocketCall($connection, Message::text('{"quantity":1}'));
 * $decode = static fn(WebSocketCall $call): array => json_decode($call->message->payload, true);
 *
 * assert($decode($call) === ['quantity' => 1] && $call->connection->path() === '/orders');
 * ```
 *
 * References: ADR-016, ADR-023; RFC 6455 §6.2.
 *
 * @see https://github.com/KaririCode-PHP/websocket
 *
 * @api
 */
final readonly class WebSocketCall
{
    public function __construct(
        public Connection $connection,
        public Message $message,
    ) {}
}
