<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use DateTimeImmutable;
use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Adaptive\AdaptiveControl;
use KaririCode\Framework\Core\Adaptive\Comparison;
use KaririCode\Framework\Core\Adaptive\ThresholdRule;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Http\FlowHandler;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Tests\Support\FrozenClock;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * ARFA 1.3 §3.3 over HTTP: a PSR-7 request decoded into the flow's
 * input, the flow, and the FlowResult encoded into the response.
 */
#[CoversClass(FlowHandler::class)]
final class FlowHandlerTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $persisted;

    #[\Override]
    protected function setUp(): void
    {
        $this->persisted = new \ArrayObject();
    }

    #[Test]
    public function aValidRequestBecomesStateAndTheEncoderAnswers(): void
    {
        $response = $this->handler()->handle(self::signUp(['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"email":"ana@example.com","name":"Ana","version":2}', (string) $response->getBody());
        self::assertSame(['ana@example.com'], $this->persisted->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRejectedRequestIsAnsweredWithItsErrorsAndNeverBecomesState(): void
    {
        $response = $this->handler()->handle(self::signUp(['email' => 'nope', 'name' => 'Ana']));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('{"errors":{"email":["The email must be a valid email address."]}}', (string) $response->getBody());
        self::assertSame([], $this->persisted->getArrayCopy());
    }

    #[Test]
    public function theMetadataClosureCarriesTheRequestIdIntoTheState(): void
    {
        $handler = new FlowHandler(
            flow: $this->flow(),
            decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
            encode: static fn(FlowResult $result): ResponseInterface => new Response(200, '', [], \KaririCode\Http\Core\Message\Stream::fromString(json_encode($result->run?->state->metadata, JSON_THROW_ON_ERROR))),
            metadata: static fn(ServerRequestInterface $request): array => ['correlation_id' => $request->getHeaderLine('X-Request-Id')],
        );

        $response = $handler->handle(self::signUp(['email' => 'ana@example.com', 'name' => 'Ana'])->withHeader('X-Request-Id', 'req-7'));

        self::assertSame('{"correlation_id":"req-7"}', (string) $response->getBody());
    }

    #[Test]
    public function everyRequestRunsTheFlowTheHandlerWasBuiltWith(): void
    {
        $control = new AdaptiveControl([
            new ThresholdRule(metric: 'processor.persist.success', comparison: Comparison::Above, threshold: 0.0, action: AdaptationAction::skipStage('persist')),
        ]);
        /** @var \ArrayObject<int, list<string>> $skippedNext */
        $skippedNext = new \ArrayObject();
        $handler = new FlowHandler(
            flow: $this->flow($control),
            decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
            encode: static function (FlowResult $result) use ($skippedNext): ResponseInterface {
                $skippedNext->append($result->next->pipeline->skipped);

                return new Response(201);
            },
        );

        $handler->handle(self::signUp(['email' => 'ana@example.com', 'name' => 'Ana']));
        $handler->handle(self::signUp(['email' => 'bia@example.com', 'name' => 'Bia']));

        self::assertSame(['ana@example.com', 'bia@example.com'], $this->persisted->getArrayCopy(), 'the adaptation of the first request does not reach the second');
        self::assertSame([['persist'], ['persist']], $skippedNext->getArrayCopy(), 'each request still sees the flow its rules would run next');
        self::assertSame([], $handler->flow->pipeline->skipped);
    }

    #[Test]
    public function theKernelServesTheHandlerBehindItsMiddleware(): void
    {
        $stamp = new class implements MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                return $handler->handle($request)->withHeader('X-Served-By', 'kernel');
            }
        };

        $response = (new HttpKernel($this->handler(), [$stamp]))->handle(self::signUp(['email' => 'ana@example.com', 'name' => 'Ana']));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('kernel', $response->getHeaderLine('X-Served-By'));
    }

    private function handler(): FlowHandler
    {
        return new FlowHandler(
            flow: $this->flow(),
            decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
            encode: static fn(FlowResult $result): ResponseInterface => self::encode($result),
        );
    }

    private static function encode(FlowResult $result): ResponseInterface
    {
        if ($result->isRejected()) {
            $messages = [];

            foreach ($result->errors as $error) {
                $messages[$error->field][] = $error->message;
            }

            return new Response(422, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode(['errors' => $messages], JSON_THROW_ON_ERROR)));
        }

        $state = $result->run?->state;
        $signUp = $state?->data;

        return new Response(201, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString(json_encode([
            'email' => $signUp instanceof SignUp ? $signUp->email : null,
            'name' => $signUp instanceof SignUp ? $signUp->name : null,
            'version' => $state?->version,
        ], JSON_THROW_ON_ERROR)));
    }

    /** @param array<string, string> $body */
    private static function signUp(array $body): ServerRequestInterface
    {
        return (new ServerRequest('POST', '/sign-up'))->withParsedBody($body);
    }

    private function flow(?AdaptiveControl $control = null): Flow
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

        return new Flow(preparation: $preparation, pipeline: $pipeline, retention: RetentionPolicy::bounded(10), control: $control, clock: new FrozenClock(new DateTimeImmutable('@1000000000')));
    }

    private static function field(mixed $fields, string $name): string
    {
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    }
}
