<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Observability;

use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Observability\Contract\Observability;

// ── Integration: BootTelemetry ───────────────────────────────────────
// The BootReport of an application, exported to kariricode/observability.
// ─────────────────────────────────────────────────────────────────────

/**
 * Exports the report of a boot to kariricode/observability 7 (ADR-022):
 * `framework.boot.duration_ms`, a histogram of the boot, and
 * `framework.boot.providers`, a gauge of the providers it registered, both
 * labelled with the `environment`. Under PHP-FPM every request boots, so
 * the histogram shows what the framework-boot lane counts in instructions
 * (ADR-021), in time.
 *
 * Preconditions: the report is the one Application::boot() returned.
 *
 * Thread-safety: immutable; the metrics are the observability's.
 *
 * Side effects: records metrics through Observability.
 *
 * Example:
 *
 * ```php
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 * use KaririCode\Framework\Integration\Observability\BootTelemetry;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\ObservabilityFacade;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $metrics = new MetricRegistry();
 * $observability = new ObservabilityFacade(new StructuredLogger(), $metrics, new Tracer());
 * $report = Application::create(__DIR__, Environment::Testing, new Container())->boot();
 *
 * (new BootTelemetry($observability))($report);
 *
 * assert(count($metrics->collect()->histograms) === 1);   // framework.boot.duration_ms
 * assert(count($metrics->collect()->gauges) === 1);       // framework.boot.providers
 * ```
 *
 * References: ADR-021, ADR-022.
 *
 * @see https://github.com/KaririCode-PHP/observability
 *
 * @api
 */
final readonly class BootTelemetry
{
    public function __construct(
        private Observability $observability,
    ) {}

    public function __invoke(BootReport $report): void
    {
        $labels = ['environment' => $report->environment->value];

        $this->observability->histogram(metric: 'framework.boot.duration_ms', value: $report->durationMs, labels: $labels);
        $this->observability->gauge(metric: 'framework.boot.providers', value: (float) \count($report->providers), labels: $labels);
    }
}
