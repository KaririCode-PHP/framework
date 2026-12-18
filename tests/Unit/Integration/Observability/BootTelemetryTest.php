<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Integration\Observability;

use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Integration\Observability\BootTelemetry;
use KaririCode\Framework\Tests\Support\AlphaProvider;
use KaririCode\Framework\Tests\Support\BetaProvider;
use KaririCode\Framework\Tests\Support\RecordingObservability;
use KaririCode\Observability\Core\Logging\StructuredLogger;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Core\ObservabilityFacade;
use KaririCode\Observability\Core\Tracing\Tracer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The report of a boot exported through kariricode/observability's facade (ADR-022). */
#[CoversClass(BootTelemetry::class)]
final class BootTelemetryTest extends TestCase
{
    #[Test]
    public function aBootRecordsItsDurationAndItsProvidersUnderTheEnvironment(): void
    {
        $observability = new RecordingObservability();

        (new BootTelemetry($observability))(new BootReport(environment: Environment::Staging, providers: [AlphaProvider::class, BetaProvider::class], durationMs: 2.5));

        self::assertSame([
            ['histogram', 'framework.boot.duration_ms', 2.5, ['environment' => 'staging']],
            ['gauge', 'framework.boot.providers', 2.0, ['environment' => 'staging']],
        ], $observability->metrics);
    }

    #[Test]
    public function theReleasedRegistryKeepsTheBootsMetrics(): void
    {
        $registry = new MetricRegistry();

        (new BootTelemetry(new ObservabilityFacade(new StructuredLogger(), $registry, new Tracer())))(new BootReport(environment: Environment::Production, providers: [AlphaProvider::class], durationMs: 1.25));
        $snapshot = $registry->collect();

        self::assertSame(['framework.boot.providers{environment=production}'], array_keys($snapshot->gauges));
        self::assertSame(1.0, $snapshot->gauges['framework.boot.providers{environment=production}']->value());
        self::assertSame(['framework.boot.duration_ms{environment=production}'], array_keys($snapshot->histograms));
    }
}
