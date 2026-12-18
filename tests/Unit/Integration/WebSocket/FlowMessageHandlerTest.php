<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\WebSocket;

use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Integration\WebSocket\FlowMessageHandler;
use KaririCode\Framework\Integration\WebSocket\WebSocketCall;
use KaririCode\Framework\Tests\Support\RecordingConnection;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\WebSocket\Core\Message\Message;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** A flow for each message of a connection of the released kariricode/websocket 6 (ADR-023). */
#[CoversClass(FlowMessageHandler::class)]
#[CoversClass(WebSocketCall::class)]
final class FlowMessageHandlerTest extends TestCase
{
    #[Test]
    public function aMessageIsAnsweredWithWhatTheEncoderBuilds(): void
    {
        $connection = new RecordingConnection();
        self::handler()->onMessage($connection, Message::text('{"email":" ANA@EXAMPLE.COM ","name":"ana"}'));

        self::assertSame(['{"welcome":"Ana"}'], array_map(static fn(Message $message): string => $message->payload, $connection->sent));
    }

    #[Test]
    public function aRejectedMessageIsAnsweredWithTheFailureAndEveryError(): void
    {
        $connection = new RecordingConnection();
        self::handler()->onMessage($connection, Message::text('{"email":"nope","name":""}'));
        $answer = json_decode($connection->sent[0]->payload ?? '', true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);
        $error = $answer['error'] ?? null;
        self::assertIsArray($error);

        self::assertCount(1, $connection->sent);
        self::assertTrue($connection->sent[0]->isText());
        self::assertSame('VALIDATION', $error['code'] ?? null);
        self::assertSame([
            ['field' => 'email', 'code' => 'email', 'message' => 'The email must be a <valid> email address.'],
            ['field' => 'name', 'code' => 'required', 'message' => 'The name is required.'],
        ], $error['errors'] ?? null);
    }

    #[Test]
    public function anEncoderThatBuildsNoMessageSendsNothing(): void
    {
        $connection = new RecordingConnection();
        $handler = new FlowMessageHandler(new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(WebSocketCall $call): mixed => json_decode($call->message->payload, true),
            encode: FlowMessageHandler::reply(static fn(FlowResult $result): ?Message => null),
        ));

        $handler->onMessage($connection, Message::text('{"email":"ana@example.com","name":"ana"}'));

        self::assertSame([], $connection->sent);
    }

    #[Test]
    public function theOtherEventsLeaveTheConnectionAlone(): void
    {
        $connection = new RecordingConnection();
        $handler = self::handler();

        $handler->onOpen($connection);
        $handler->onError($connection, new RuntimeException('A stage failed.'));
        $handler->onClose($connection, 1000, '');

        self::assertSame([], $connection->sent, 'the server answers a thrown failure itself');
    }

    private static function handler(): FlowMessageHandler
    {
        return new FlowMessageHandler(new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(WebSocketCall $call): mixed => json_decode($call->message->payload, true),
            encode: FlowMessageHandler::reply(static fn(FlowResult $result): ?Message => $result->run?->state->data instanceof SignUp
                ? Message::text(json_encode(['welcome' => $result->run->state->data->name], JSON_THROW_ON_ERROR))
                : null),
        ));
    }
}
