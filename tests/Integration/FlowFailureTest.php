<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use ArrayObject;
use Closure;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Http\FlowHandler;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Tests\Support\FailingFlow;
use KaririCode\Framework\Tests\Support\Outcome;
use KaririCode\Framework\Tests\Support\QueuedPromiseFactory;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\Framework\Tests\Support\TaskQueue;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

/**
 * A run that throws, on the three ways a flow is served (ADR-024):
 * FlowEdge::handle(), FlowEdge::handleAsync() and FlowHandler::handle().
 * observeFailure hears of it once, and the caller receives what the flow
 * threw.
 */
#[CoversClass(FlowEdge::class)]
#[CoversClass(FlowHandler::class)]
final class FlowFailureTest extends TestCase
{
    /**
     * Each way: serves the request, records what the edge calls, and
     * returns what reached the caller, a Throwable or the answer.
     *
     * @return iterable<string, array{Closure(Flow, (Closure(Throwable, ServerRequestInterface): mixed)|null, ServerRequestInterface, ArrayObject<int, string>): mixed}>
     */
    public static function servings(): iterable
    {
        yield 'FlowEdge::handle()' => [static function (Flow $flow, ?Closure $observeFailure, ServerRequestInterface $request, ArrayObject $calls): mixed {
            try {
                return self::edge(flow: $flow, observeFailure: $observeFailure, calls: $calls)->handle($request);
            } catch (Throwable $error) {
                return $error;
            }
        }];

        yield 'FlowEdge::handleAsync()' => [static function (Flow $flow, ?Closure $observeFailure, ServerRequestInterface $request, ArrayObject $calls): mixed {
            $tasks = new TaskQueue();
            $outcome = Outcome::of(self::edge(flow: $flow, observeFailure: $observeFailure, calls: $calls)->handleAsync($request, new QueuedPromiseFactory($tasks)));
            $tasks->run();

            return $outcome->reason ?? $outcome->value;
        }];

        yield 'FlowHandler::handle()' => [static function (Flow $flow, ?Closure $observeFailure, ServerRequestInterface $request, ArrayObject $calls): mixed {
            $handler = new FlowHandler(
                flow: $flow,
                decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
                encode: static function () use ($calls): Response {
                    $calls->append('encode');

                    return new Response(200);
                },
                observe: static function () use ($calls): void {
                    $calls->append('observe');
                },
                observeFailure: $observeFailure,
            );

            try {
                return $handler->handle($request);
            } catch (Throwable $error) {
                return $error;
            }
        }];
    }

    /** @param Closure(Flow, (Closure(Throwable, ServerRequestInterface): mixed)|null, ServerRequestInterface, ArrayObject<int, string>): mixed $serve */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('servings')]
    public function aStageThatThrowsIsObservedOnceAndReachesTheCaller(Closure $serve): void
    {
        $cause = new RuntimeException('card declined');
        $request = self::request();
        $calls = self::calls();
        /** @var ArrayObject<int, array{Throwable, ServerRequestInterface}> $failures */
        $failures = new ArrayObject();

        $error = $serve(FailingFlow::throwing($cause), static function (Throwable $error, ServerRequestInterface $request) use ($failures): void {
            $failures->append([$error, $request]);
        }, $request, $calls);

        self::assertInstanceOf(StageFailedException::class, $error);
        self::assertSame(FrameworkCode::StageFailed, $error->errorCode);
        self::assertSame($cause, $error->getPrevious());
        self::assertSame([[$error, $request]], $failures->getArrayCopy());
        self::assertSame([], $calls->getArrayCopy(), 'neither observe nor the encoder runs');
    }

    /** @param Closure(Flow, (Closure(Throwable, ServerRequestInterface): mixed)|null, ServerRequestInterface, ArrayObject<int, string>): mixed $serve */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('servings')]
    public function aTelemetryThatThrowsDoesNotReplaceTheFailureOfTheRun(Closure $serve): void
    {
        $error = $serve(FailingFlow::throwing(new RuntimeException('card declined')), static fn(Throwable $error): mixed => throw new LogicException('telemetry down'), self::request(), self::calls());

        self::assertInstanceOf(StageFailedException::class, $error);
    }

    /** @param Closure(Flow, (Closure(Throwable, ServerRequestInterface): mixed)|null, ServerRequestInterface, ArrayObject<int, string>): mixed $serve */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('servings')]
    public function aFailureReachesTheCallerWithoutTelemetryToo(Closure $serve): void
    {
        self::assertInstanceOf(StageFailedException::class, $serve(FailingFlow::throwing(new RuntimeException('card declined')), null, self::request(), self::calls()));
    }

    /** @param Closure(Flow, (Closure(Throwable, ServerRequestInterface): mixed)|null, ServerRequestInterface, ArrayObject<int, string>): mixed $serve */
    #[Test]
    #[DataProvider('servings')]
    public function aRunThatReturnsIsNoFailure(Closure $serve): void
    {
        $calls = self::calls();

        $serve(SignUpFlow::build(), static function () use ($calls): void {
            $calls->append('observeFailure');
        }, self::request(), $calls);

        self::assertSame(['observe', 'encode'], $calls->getArrayCopy());
    }

    #[Test]
    public function aDecoderOrAnEncoderThatThrowsIsNoFailureOfTheRun(): void
    {
        $defect = new LogicException('not the flow');
        $calls = self::calls();
        $observeFailure = static function () use ($calls): void {
            $calls->append('observeFailure');
        };
        $throws = static fn(): mixed => throw $defect;
        $tasks = new TaskQueue();
        $promises = new QueuedPromiseFactory($tasks);
        $reached = [];

        foreach ([
            new FlowEdge(flow: SignUpFlow::build(), decode: $throws, encode: static fn(): null => null, observeFailure: $observeFailure),
            new FlowEdge(flow: SignUpFlow::build(), decode: static fn(): array => [], encode: $throws, observeFailure: $observeFailure),
        ] as $edge) {
            try {
                $edge->handle(null);
            } catch (LogicException $error) {
                $reached[] = $error;
            }

            $outcome = Outcome::of($edge->handleAsync(null, $promises));
            $tasks->run();
            $reached[] = $outcome->reason;
        }

        self::assertSame([$defect, $defect, $defect, $defect], $reached);
        self::assertSame([], $calls->getArrayCopy());
    }

    /**
     * @param (Closure(Throwable, ServerRequestInterface): mixed)|null $observeFailure
     * @param ArrayObject<int, string>                                 $calls
     *
     * @return FlowEdge<ServerRequestInterface>
     */
    private static function edge(Flow $flow, ?Closure $observeFailure, ArrayObject $calls): FlowEdge
    {
        return new FlowEdge(
            flow: $flow,
            decode: static fn(ServerRequestInterface $request): mixed => $request->getParsedBody(),
            encode: static function () use ($calls): string {
                $calls->append('encode');

                return 'done';
            },
            observe: static function () use ($calls): void {
                $calls->append('observe');
            },
            observeFailure: $observeFailure,
        );
    }

    /** @return ArrayObject<int, string> */
    private static function calls(): ArrayObject
    {
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();

        return $calls;
    }

    private static function request(): ServerRequestInterface
    {
        return (new ServerRequest('POST', '/sign-up'))->withParsedBody(['email' => 'ana@example.com', 'name' => 'ana']);
    }
}
