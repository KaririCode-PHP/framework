<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Grpc;

use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\NotAGrpcResponseException;
use KaririCode\Framework\Integration\Grpc\FlowService;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Enum\StatusCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Flows as the methods of a gRPC service of the released kariricode/grpc 6 (ADR-023). */
#[CoversClass(FlowService::class)]
#[CoversClass(NotAGrpcResponseException::class)]
final class FlowServiceTest extends TestCase
{
    #[Test]
    public function aMethodAnswersWithTheMessageItsEncoderBuilds(): void
    {
        $service = self::service();
        $response = $service->handle('SignUp', self::request('{"email":" ANA@EXAMPLE.COM ","name":"ana"}'));

        self::assertSame('users.Accounts', $service->serviceName());
        self::assertTrue($response->isOk());
        self::assertSame('{"name":"Ana"}', $response->message);
    }

    #[Test]
    public function aRejectedCallIsAnInvalidArgumentWithAViolationPerError(): void
    {
        $response = self::service()->handle('SignUp', self::request('{"email":"nope","name":""}'));

        self::assertSame(StatusCode::InvalidArgument, $response->status->code);
        self::assertSame([
            ['type' => 'FieldViolation', 'field' => 'email', 'description' => 'The email must be a <valid> email address.', 'reason' => 'email'],
            ['type' => 'FieldViolation', 'field' => 'name', 'description' => 'The name is required.', 'reason' => 'required'],
        ], $response->status->details);
    }

    #[Test]
    public function aMethodWithoutAnEdgeIsUnimplemented(): void
    {
        self::assertSame(StatusCode::Unimplemented, self::service()->handle('Delete', self::request('{}'))->status->code);
    }

    #[Test]
    public function anEncoderThatAnswersNoResponseIsTheApplicationsDefect(): void
    {
        $service = new FlowService('users.Accounts', ['SignUp' => new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(GrpcRequest $request): mixed => json_decode($request->message, true),
            encode: static fn(FlowResult $result): string => 'not a response',
        )]);

        try {
            $service->handle('SignUp', self::request('{"email":"ana@example.com","name":"ana"}'));
            self::fail('Expected NotAGrpcResponseException 9372');
        } catch (NotAGrpcResponseException $e) {
            self::assertSame(FrameworkCode::NotAGrpcResponse, $e->errorCode);
            self::assertSame('string', $e->type);
            self::assertSame('[FW_9372] The encoder of a gRPC edge answers with a KaririCode\\Grpc\\Core\\Message\\GrpcResponse, not string.', $e->getMessage());
        }
    }

    private static function service(): FlowService
    {
        return new FlowService('users.Accounts', ['SignUp' => new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(GrpcRequest $request): mixed => json_decode($request->message, true),
            encode: FlowService::reply(static fn(FlowResult $result): string => json_encode(['name' => $result->run?->state->data instanceof SignUp ? $result->run->state->data->name : ''], JSON_THROW_ON_ERROR)),
        )]);
    }

    private static function request(string $message): GrpcRequest
    {
        return new GrpcRequest(service: 'users.Accounts', method: 'SignUp', message: $message);
    }
}
