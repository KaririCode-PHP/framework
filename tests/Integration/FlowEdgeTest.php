<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use ArrayObject;
use DateTimeImmutable;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Tests\Support\FrozenClock;
use KaririCode\Framework\Tests\Support\SignUp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * ARFA 1.3 §6.2 and Appendix D, "protocol adapter decode/encode
 * round-trips correctly": one flow behind the native request and answer
 * of a command line, a gRPC call and a GraphQL mutation (ADR-016).
 */
#[CoversClass(FlowEdge::class)]
final class FlowEdgeTest extends TestCase
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $persisted;

    #[\Override]
    protected function setUp(): void
    {
        $this->persisted = new ArrayObject();
    }

    /**
     * Each protocol: its native request, how it decodes, how it encodes, and
     * what it answers for a valid sign-up and for a rejected one.
     *
     * @return iterable<string, array{mixed, mixed, \Closure(mixed): mixed, \Closure(FlowResult, mixed): mixed, mixed, mixed}>
     */
    public static function protocols(): iterable
    {
        yield 'a command line: options in, exit status and output out' => [
            ['--email= ANA@EXAMPLE.COM ', '--name=ana'],
            ['--email=nope', '--name=ana'],
            self::decodeCommandLine(...),
            static fn(FlowResult $result): mixed => $result->isRejected()
                ? ['exit' => 65, 'stderr' => self::messages($result)]
                : ['exit' => 0, 'stdout' => self::email($result)],
            ['exit' => 0, 'stdout' => 'ana@example.com'],
            ['exit' => 65, 'stderr' => ['email' => 'The email must be a valid email address.']],
        ];

        yield 'a unary gRPC call: a message in, a message out' => [
            self::message(email: ' ANA@EXAMPLE.COM ', name: 'ana'),
            self::message(email: 'nope', name: 'ana'),
            static fn(mixed $message): mixed => $message instanceof stdClass ? get_object_vars($message) : [],
            static fn(FlowResult $result): mixed => $result->isRejected()
                ? self::message(status: 'INVALID_ARGUMENT', details: self::messages($result))
                : self::message(status: 'OK', email: self::email($result)),
            self::message(status: 'OK', email: 'ana@example.com'),
            self::message(status: 'INVALID_ARGUMENT', details: ['email' => 'The email must be a valid email address.']),
        ];

        yield 'a GraphQL mutation: arguments in, data or errors out' => [
            ['input' => ['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']],
            ['input' => ['email' => 'nope', 'name' => 'ana']],
            static fn(mixed $arguments): mixed => is_array($arguments) ? $arguments['input'] ?? null : null,
            static fn(FlowResult $result): mixed => $result->isRejected()
                ? ['errors' => self::messages($result)]
                : ['data' => ['signUp' => ['email' => self::email($result)]]],
            ['data' => ['signUp' => ['email' => 'ana@example.com']]],
            ['errors' => ['email' => 'The email must be a valid email address.']],
        ];
    }

    private static function decodeCommandLine(mixed $argv): mixed
    {
        $options = [];

        foreach (is_array($argv) ? $argv : [] as $argument) {
            [$name, $value] = explode('=', is_string($argument) ? $argument : '', 2) + [1 => ''];
            $options[ltrim($name, '-')] = $value;
        }

        return $options;
    }

    /**
     * @param \Closure(mixed): mixed             $decode
     * @param \Closure(FlowResult, mixed): mixed $encode
     */
    #[Test]
    #[DataProvider('protocols')]
    public function theSameFlowRoundTripsOnEveryProtocol(mixed $valid, mixed $invalid, \Closure $decode, \Closure $encode, mixed $accepted, mixed $refused): void
    {
        $edge = new FlowEdge(flow: $this->flow(), decode: $decode, encode: $encode);

        self::assertEquals($accepted, $edge->handle($valid));
        self::assertEquals($refused, $edge->handle($invalid));
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy(), 'only the valid request becomes state');
    }

    #[Test]
    public function observeExportsTheRunOnceBeforeTheEncoder(): void
    {
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static function (FlowResult $result) use ($calls): string {
                $calls[] = 'encode';

                return 'done';
            },
            observe: static function (FlowResult $result, mixed $request) use ($calls): void {
                $calls[] = sprintf('observe %s %s', $result->run === null ? 'rejected' : 'completed', is_array($request) ? 'request' : '?');
            },
        );

        self::assertSame('done', $edge->handle(['email' => 'ana@example.com', 'name' => 'ana']));
        self::assertSame(['observe completed request', 'encode'], $calls->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedInputIsObservedToo(): void
    {
        /** @var ArrayObject<int, bool> $rejected */
        $rejected = new ArrayObject();
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static fn(FlowResult $result): int => count($result->errors),
            observe: static function (FlowResult $result) use ($rejected): void {
                $rejected[] = $result->isRejected();
            },
        );

        self::assertSame(1, $edge->handle(['email' => 'nope', 'name' => 'ana']));
        self::assertSame([true], $rejected->getArrayCopy());
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    public function theMetadataClosureCarriesTheRequestIdIntoTheState(): void
    {
        $edge = new FlowEdge(
            flow: $this->flow(),
            decode: static fn(mixed $request): mixed => is_array($request) ? $request['body'] ?? null : null,
            encode: static fn(FlowResult $result): mixed => $result->run?->state->metadata,
            metadata: static fn(mixed $request): array => ['correlation_id' => is_array($request) ? $request['id'] ?? '' : ''],
        );

        $metadata = $edge->handle(['id' => 'req-42', 'body' => ['email' => 'ana@example.com', 'name' => 'ana']]);

        self::assertIsArray($metadata);
        self::assertSame('req-42', $metadata['correlation_id'] ?? null);
    }

    private function flow(): Flow
    {
        $persisted = $this->persisted;
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? strtolower(trim($value)) : $value, $raw) : $raw,
            validate: static fn(mixed $clean): array => is_array($clean) && is_string($clean['email'] ?? null) && str_contains($clean['email'], '@')
                ? []
                : [new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.')],
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );
        $pipeline = new StatePipeline(
            stages: [
                Stage::data('normalize', static fn(SignUp $signUp): SignUp => new SignUp(email: $signUp->email, name: ucfirst($signUp->name))),
                Stage::state('persist', static function (PayloadState $state) use ($persisted): PayloadState {
                    $persisted->append($state->data instanceof SignUp ? $state->data->email : '');

                    return $state;
                }),
            ],
            strategy: ErrorStrategy::FailFast,
        );

        return new Flow(preparation: $preparation, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), clock: new FrozenClock(new DateTimeImmutable('@1000000000')));
    }

    private static function email(FlowResult $result): string
    {
        $signUp = $result->run?->state->data;

        return $signUp instanceof SignUp ? $signUp->email : '';
    }

    /** @return array<string, string> */
    private static function messages(FlowResult $result): array
    {
        $messages = [];

        foreach ($result->errors as $error) {
            $messages[$error->field] = $error->message;
        }

        return $messages;
    }

    private static function message(mixed ...$fields): stdClass
    {
        return (object) $fields;
    }

    private static function field(mixed $fields, string $name): string
    {
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    }
}
