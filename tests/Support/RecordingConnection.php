<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\WebSocket\Contract\Connection;
use KaririCode\WebSocket\Core\Handshake\HandshakeRequest;
use KaririCode\WebSocket\Core\Message\Message;
use KaririCode\WebSocket\Enum\CloseCode;
use KaririCode\WebSocket\Enum\ConnectionState;
use LogicException;
use Override;

/** A kariricode/websocket connection that keeps what it is sent and refuses what the adapters must not do. */
final class RecordingConnection implements Connection
{
    /** @var list<Message> */
    public array $sent = [];

    #[Override]
    public function id(): string
    {
        return 'c-1';
    }

    #[Override]
    public function state(): ConnectionState
    {
        return ConnectionState::Open;
    }

    #[Override]
    public function remoteAddress(): string
    {
        return '127.0.0.1:50000';
    }

    #[Override]
    public function request(): HandshakeRequest
    {
        throw new LogicException('The adapters read no handshake.');
    }

    #[Override]
    public function path(): string
    {
        return '/chat';
    }

    #[Override]
    public function subprotocol(): ?string
    {
        return null;
    }

    #[Override]
    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }

    #[Override]
    public function ping(string $payload = ''): void {}

    #[Override]
    public function close(CloseCode|int $code = CloseCode::NormalClosure, string $reason = ''): void
    {
        throw new LogicException('The adapters close no connection.');
    }

    #[Override]
    public function attribute(string $name, mixed $default = null): mixed
    {
        return $default;
    }

    #[Override]
    public function putAttribute(string $name, mixed $value): void {}

    /** @return array<string, mixed> */
    #[Override]
    public function attributes(): array
    {
        return [];
    }
}
