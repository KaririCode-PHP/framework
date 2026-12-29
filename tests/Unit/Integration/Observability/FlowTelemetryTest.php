<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Observability;

use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Tests\Support\FailingFlow;
use KaririCode\Framework\Tests\Support\RecordingObservability;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Each run of a flow, failed ones included, exported through kariricode/observability's facade (ADR-022, ADR-024). */
#[CoversClass(FlowTelemetry::class)]
final class FlowTelemetryTest extends TestCase
{
    #[Test]
    public function aCompletedRunCountsItsOutcomeAndItsDurations(): void
    {
        $observability = new RecordingObservability();
        self::edge($observability)->handle(['email' => 'ana@example.com', 'name' => 'ana']);

        self::assertSame(['increment', 'flow.runs', 1.0, ['flow' => 'users.sign-up', 'outcome' => 'completed']], $observability->metrics[0]);
        self::assertSame(['histogram', 'flow.duration_ms'], array_slice($observability->metrics[1], 0, 2));
        self::assertSame(['flow' => 'users.sign-up'], $observability->metrics[1][3]);
        self::assertSame(['histogram', 'flow.stage.duration_ms'], array_slice($observability->metrics[2], 0, 2));
        self::assertSame(['flow' => 'users.sign-up', 'stage' => 'normalize', 'outcome' => 'succeeded'], $observability->metrics[2][3]);
        self::assertCount(3, $observability->metrics);
    }

    #[Test]
    public function aRejectedRunCountsItsErrorsByCodeAndRecordsNoDuration(): void
    {
        $observability = new RecordingObservability();
        self::edge($observability)->handle(['email' => 'nope', 'name' => '']);

        self::assertSame([
            ['increment', 'flow.runs', 1.0, ['flow' => 'users.sign-up', 'outcome' => 'rejected']],
            ['increment', 'flow.preparation.errors', 1.0, ['flow' => 'users.sign-up', 'code' => 'email']],
            ['increment', 'flow.preparation.errors', 1.0, ['flow' => 'users.sign-up', 'code' => 'required']],
        ], $observability->metrics);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRunThatThrowsCountsAsFailedAndReachesTheCaller(): void
    {
        $observability = new RecordingObservability();
        $edge = self::edge($observability, FailingFlow::throwing(new RuntimeException('card 4111 declined')));

        try {
            $edge->handle(['card' => '4111']);
            self::fail('Expected StageFailedException 9343');
        } catch (StageFailedException) {
            self::assertSame([
                ['increment', 'flow.runs', 1.0, ['flow' => 'users.sign-up', 'outcome' => 'failed', 'error.type' => StageFailedException::class]],
            ], $observability->metrics);
        }
    }

    #[Test]
    public function anAnonymousFailureIsLabelledWithoutItsPath(): void
    {
        $observability = new RecordingObservability();
        (new FlowTelemetry($observability, 'users.sign-up'))->failed(new class extends RuntimeException {}, null);

        self::assertSame('RuntimeException@anonymous', $observability->metrics[0][3]['error.type']);
    }

    #[Test]
    public function theReleasedRegistryKeepsEveryMetricOfARun(): void
    {
        $registry = new MetricRegistry();
        $observability = new ObservabilityFacade(new StructuredLogger(), $registry, new Tracer());
        $edge = self::edge($observability);

        $edge->handle(['email' => 'ana@example.com', 'name' => 'ana']);
        $edge->handle(['email' => 'nope', 'name' => '']);
        (new FlowTelemetry($observability, 'users.sign-up'))->failed(new RuntimeException(), null);
        $snapshot = $registry->collect();

        self::assertSame([
            'flow.preparation.errors{code=email,flow=users.sign-up}',
            'flow.preparation.errors{code=required,flow=users.sign-up}',
            'flow.runs{error.type=RuntimeException,flow=users.sign-up,outcome=failed}',
            'flow.runs{flow=users.sign-up,outcome=completed}',
            'flow.runs{flow=users.sign-up,outcome=rejected}',
        ], self::sorted(array_keys($snapshot->counters)), 'the facade drops a metric the registry refuses, so the names must pass it');
        self::assertSame([
            'flow.duration_ms{flow=users.sign-up}',
            'flow.stage.duration_ms{flow=users.sign-up,outcome=succeeded,stage=normalize}',
        ], self::sorted(array_keys($snapshot->histograms)));
    }

    /**
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private static function sorted(array $keys): array
    {
        sort($keys);

        return $keys;
    }

    /** @return FlowEdge<mixed> */
    private static function edge(Observability $observability, ?Flow $flow = null): FlowEdge
    {
        $telemetry = new FlowTelemetry($observability, 'users.sign-up');

        return new FlowEdge(
            flow: $flow ?? SignUpFlow::build(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static fn(FlowResult $result): bool => $result->isRejected(),
            observe: $telemetry(...),
            observeFailure: $telemetry->failed(...),
        );
    }
}
