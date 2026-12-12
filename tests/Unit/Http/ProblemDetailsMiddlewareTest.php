<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Http;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Resilience\CallNotPermittedException;
use KaririCode\Framework\Http\HttpKernel;
use KaririCode\Framework\Http\ProblemDetailsMiddleware;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(ProblemDetailsMiddleware::class)]
final class ProblemDetailsMiddlewareTest extends TestCase
{
    #[Test]
    public function aResponseWithoutExceptionPassesThrough(): void
    {
        $answer = new Response(201);

        self::assertSame($answer, self::middleware()->process(new ServerRequest('GET', '/'), self::answering($answer)));
    }

    #[Test]
    #[DataProvider('families')]
    public function eachFamilyIsAnsweredWithItsStatus(\Throwable $error, int $status, string $title): void
    {
        $response = self::middleware()->process(new ServerRequest('GET', '/'), self::throwing($error));

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($title, $response->getReasonPhrase());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(['type' => 'about:blank', 'title' => $title, 'status' => $status], array_slice(self::body($response), 0, 3));
    }

    /** @return iterable<string, array{\Throwable, int, string}> */
    public static function families(): iterable
    {
        yield 'Validation' => [new class ('[APP_1] The email is required.') extends \DomainException implements Validation {}, 422, 'Unprocessable Content'];
        yield 'NotFound' => [new class ('[APP_2] Order 42 does not exist.') extends \RuntimeException implements NotFound {}, 404, 'Not Found'];
        yield 'Protocol' => [new class ('[APP_3] Malformed JSON.') extends \UnexpectedValueException implements Protocol {}, 400, 'Bad Request'];
        yield 'Configuration' => [new class ('[APP_4] DSN missing.') extends \LogicException implements Configuration {}, 500, 'Internal Server Error'];
        yield 'ContainerFailure' => [new class ('[APP_5] Factory failed.') extends \RuntimeException implements ContainerFailure {}, 500, 'Internal Server Error'];
        yield 'Runtime' => [new class ('[APP_6] Database down.') extends \RuntimeException implements Runtime {}, 500, 'Internal Server Error'];
        yield 'an open circuit with its delay' => [self::openCircuit(30), 503, 'Service Unavailable'];
        yield 'an open circuit without delay' => [self::openCircuit(null), 500, 'Internal Server Error'];
        yield 'an exception of no family' => [new \RuntimeException('SQLSTATE[HY000] at /srv/app/src/Db.php'), 500, 'Internal Server Error'];
        yield 'an Error' => [new \TypeError('Argument #1 must be of type int'), 500, 'Internal Server Error'];
    }

    #[Test]
    public function aClientErrorCarriesTheMessageTheCallerCanAct(): void
    {
        $error = new class ('[APP_1] The email is required.') extends \DomainException implements Validation {};

        self::assertSame('[APP_1] The email is required.', self::body(self::middleware()->process(new ServerRequest('POST', '/'), self::throwing($error)))['detail']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServerErrorHidesItsMessageOutsideDebug(): void
    {
        $error = new \RuntimeException('SQLSTATE[HY000] at /srv/app/src/Db.php');

        self::assertSame('The server could not complete the request.', self::body(self::middleware()->process(new ServerRequest('GET', '/'), self::throwing($error)))['detail']);
        self::assertSame('SQLSTATE[HY000] at /srv/app/src/Db.php', self::body(self::middleware(debug: true)->process(new ServerRequest('GET', '/'), self::throwing($error)))['detail']);
    }

    #[Test]
    public function anOpenCircuitThatKnowsItsDelaySetsRetryAfter(): void
    {
        $response = self::middleware()->process(new ServerRequest('GET', '/'), self::throwing(self::openCircuit(30)));

        self::assertSame('30', $response->getHeaderLine('Retry-After'));
        self::assertFalse(self::middleware()->process(new ServerRequest('GET', '/'), self::throwing(self::openCircuit(null)))->hasHeader('Retry-After'));
    }

    #[Test]
    public function theReportClosureReceivesOnlyServerErrors(): void
    {
        /** @var \ArrayObject<int, \Throwable> $reported */
        $reported = new \ArrayObject();
        $factory = new Psr17Factory();
        $middleware = new ProblemDetailsMiddleware(responses: $factory, streams: $factory, report: static function (\Throwable $error) use ($reported): void {
            $reported->append($error);
        });
        $serverError = new \RuntimeException('Database down.');

        $middleware->process(new ServerRequest('GET', '/'), self::throwing(new class ('[APP_2] No such order.') extends \RuntimeException implements NotFound {}));
        $response = $middleware->process(new ServerRequest('GET', '/'), self::throwing($serverError));

        self::assertSame([$serverError], $reported->getArrayCopy());
        self::assertSame('The server could not complete the request.', self::body($response)['detail'], 'debug is off unless asked for');
    }

    #[Test]
    public function theBodyKeepsSlashesAndAccentsReadable(): void
    {
        $error = new class ('[APP_1] O campo e-mail/telefone é obrigatório.') extends \DomainException implements Validation {};

        $body = (string) self::middleware()->process(new ServerRequest('POST', '/'), self::throwing($error))->getBody();

        self::assertStringContainsString('"about:blank"', $body);
        self::assertStringContainsString('e-mail/telefone é obrigatório', $body);
    }

    #[Test]
    public function aMessageThatIsNotUtf8StillBecomesJson(): void
    {
        $error = new class ("[APP_3] Bad byte \xB1 in the body.") extends \UnexpectedValueException implements Protocol {};

        self::assertSame("[APP_3] Bad byte \u{FFFD} in the body.", self::body(self::middleware()->process(new ServerRequest('POST', '/'), self::throwing($error)))['detail']);
    }

    #[Test]
    public function asTheOutermostLayerItAnswersWhatOtherMiddlewareThrows(): void
    {
        $failing = new class implements \Psr\Http\Server\MiddlewareInterface {
            #[\Override]
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                throw new class ('[APP_2] Tenant unknown.') extends \RuntimeException implements NotFound {};
            }
        };

        $response = (new HttpKernel(self::answering(new Response(200)), [self::middleware(), $failing]))->handle(new ServerRequest('GET', '/'));

        self::assertSame(404, $response->getStatusCode());
    }

    private static function middleware(bool $debug = false): ProblemDetailsMiddleware
    {
        $factory = new Psr17Factory();

        return new ProblemDetailsMiddleware(responses: $factory, streams: $factory, debug: $debug);
    }

    private static function throwing(\Throwable $error): RequestHandlerInterface
    {
        return new readonly class ($error) implements RequestHandlerInterface {
            public function __construct(private \Throwable $error) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->error;
            }
        };
    }

    private static function answering(ResponseInterface $response): RequestHandlerInterface
    {
        return new readonly class ($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }

    private static function openCircuit(?int $delay): CallNotPermittedException
    {
        return new class ($delay) extends \RuntimeException implements CallNotPermittedException {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('[CB_7100] Circuit open.');
            }
        };
    }

    /** @return array<string, mixed> */
    private static function body(ResponseInterface $response): array
    {
        $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        /** @var array<string, mixed> $body */
        return $body;
    }
}
