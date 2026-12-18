<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\GraphQL;

use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\InputRejectedException;
use KaririCode\Framework\Integration\GraphQL\FlowResolver;
use KaririCode\Framework\Integration\GraphQL\GraphQLCall;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\GraphQL\Core\Definition\Argument;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Enum\OperationType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A flow as the resolver of a mutation, run by the released kariricode/graphql 6 executor (ADR-023). */
#[CoversClass(FlowResolver::class)]
#[CoversClass(GraphQLCall::class)]
#[CoversClass(InputRejectedException::class)]
final class FlowResolverTest extends TestCase
{
    #[Test]
    public function aMutationResolvesToTheValueTheEncoderShapes(): void
    {
        $response = self::signUp(['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']);

        self::assertSame(['data' => ['signUp' => ['email' => 'ana@example.com', 'name' => 'Ana']]], $response);
    }

    #[Test]
    public function rejectedArgumentsAreTheFieldsErrorWithEveryViolationInItsExtensions(): void
    {
        $response = self::signUp(['email' => 'nope', 'name' => '']);

        $errors = $response['errors'] ?? null;
        self::assertIsArray($errors);
        $error = $errors[0] ?? null;
        self::assertIsArray($error);
        self::assertSame(['signUp' => null], $response['data'] ?? null);
        self::assertSame('The input was rejected.', $error['message'] ?? null);
        self::assertSame([
            'code' => 'VALIDATION',
            'reason' => 'FW_9373',
            'errors' => [
                ['field' => 'email', 'code' => 'email', 'message' => 'The email must be a <valid> email address.'],
                ['field' => 'name', 'code' => 'required', 'message' => 'The name is required.'],
            ],
        ], $error['extensions'] ?? null);
    }

    #[Test]
    public function theRejectionCarriesTheErrorsAsDataAndNoneInItsMessage(): void
    {
        $result = SignUpFlow::build()->run(['email' => 'nope', 'name' => 'ana']);

        try {
            FlowResolver::data(static fn(FlowResult $result): mixed => null)($result, new GraphQLCall(source: null, arguments: [], context: null, info: self::info()));
            self::fail('Expected InputRejectedException 9373');
        } catch (InputRejectedException $e) {
            self::assertSame(FrameworkCode::InputRejected, $e->errorCode);
            self::assertSame($result->errors, $e->errors);
            self::assertSame('[FW_9373] The preparation of the flow rejected the arguments of the field; the errors are data.', $e->getMessage());
        }
    }

    /**
     * @param array<string, string> $arguments
     *
     * @return array<string, mixed>
     */
    private static function signUp(array $arguments): array
    {
        $user = new ObjectType('User', [new FieldDefinition('email', 'String'), new FieldDefinition('name', 'String')]);
        $resolver = new FlowResolver(new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(GraphQLCall $call): array => $call->arguments,
            encode: FlowResolver::data(static fn(FlowResult $result): ?array => $result->run?->state->data instanceof SignUp
                ? ['email' => $result->run->state->data->email, 'name' => $result->run->state->data->name]
                : null),
        ));
        $schema = new Schema(
            query: new ObjectType('Query', [new FieldDefinition('ping', 'String', resolver: static fn(): string => 'pong')]),
            mutation: new ObjectType('Mutation', [new FieldDefinition('signUp', 'User', [new Argument('email', 'String'), new Argument('name', 'String')], resolver: $resolver)]),
            types: [$user],
        );

        return (new Executor($schema))->execute(new Operation(OperationType::Mutation, [new Field('signUp', $arguments, [new Field('email'), new Field('name')])]))->toResponse();
    }

    private static function info(): \KaririCode\GraphQL\Core\Execution\ResolveInfo
    {
        $info = null;
        $schema = new Schema(query: new ObjectType('Query', [new FieldDefinition('probe', 'String', resolver: static function (mixed $source, array $arguments, mixed $context, \KaririCode\GraphQL\Core\Execution\ResolveInfo $resolveInfo) use (&$info): string {
            $info = $resolveInfo;

            return 'ok';
        })]));
        (new Executor($schema))->execute(new Operation(OperationType::Query, [new Field('probe')]));

        return $info ?? throw new \LogicException('The executor resolved no field.');
    }
}
