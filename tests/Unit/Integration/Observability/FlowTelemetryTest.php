<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Observability;

use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Integration\Observability\FlowTelemetry;
use KaririCode\Framework\Tests\Support\RecordingObservability;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Each run of a flow exported through kariricode/observability's facade (ADR-022). */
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
    public function theReleasedRegistryKeepsEveryMetricOfARun(): void
    {
        $registry = new MetricRegistry();
        $edge = self::edge(new ObservabilityFacade(new StructuredLogger(), $registry, new Tracer()));

        $edge->handle(['email' => 'ana@example.com', 'name' => 'ana']);
        $edge->handle(['email' => 'nope', 'name' => '']);
        $snapshot = $registry->collect();

        self::assertSame([
            'flow.preparation.errors{code=email,flow=users.sign-up}',
            'flow.preparation.errors{code=required,flow=users.sign-up}',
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
    private static function edge(Observability $observability): FlowEdge
    {
        return new FlowEdge(
            flow: SignUpFlow::build(),
            decode: static fn(mixed $request): mixed => $request,
            encode: static fn(FlowResult $result): bool => $result->isRejected(),
            observe: (new FlowTelemetry($observability, 'users.sign-up'))(...),
        );
    }
}
