<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\Observability;

use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Observability\Contract\Observability;
use Throwable;

// ── Integration: FlowTelemetry ───────────────────────────────────────
// The observe closures of a flow's edge, exporting each run to
// kariricode/observability.
// ─────────────────────────────────────────────────────────────────────

/**
 * Exports what each run of a flow measured to kariricode/observability 7
 * (ADR-022): pass it as the observe closure of a FlowEdge or a FlowHandler,
 * and failed() as its observeFailure, and it records, once per call, the
 * run under the flow's name:
 *
 * - `flow.runs`, a counter with the labels `flow` and `outcome`
 *   (`completed` when the pipeline ran, `rejected` when the preparation
 *   refused the input, `failed` when the run threw); a failed run also has
 *   `error.type`, the class of what it threw, as OpenTelemetry names it;
 * - `flow.preparation.errors`, for a rejected run, a counter of its
 *   errors with the labels `flow` and `code`, the stable code of each
 *   (`email`, `required`), so a dashboard shows which rules turn input
 *   away;
 * - `flow.duration_ms`, for a completed run, a histogram of the run;
 * - `flow.stage.duration_ms`, a histogram of each stage of a completed
 *   run, with the labels `flow`, `stage` and `outcome` (`succeeded`,
 *   `failed` or `skipped`).
 *
 * This is the synchronous export of ARFA 1.3 §10 (ADR-016). The labels
 * hold names the application and its rules give, never the input, the
 * errors' fields or their text: a field can be an indexed path such as
 * `items.3.sku`, which would make the labels unbounded, and a label cannot
 * carry a client's value (E-047). A run that throws has no measurements,
 * so only its outcome is exported (ADR-024); without failed() wired, it is
 * not exported at all.
 *
 * Preconditions: the flow's name is a fixed name of the application, such
 * as `orders.import`; it labels every metric.
 *
 * Thread-safety: immutable; the metrics are the observability's.
 *
 * Side effects: records metrics through Observability.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowEdge;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Integration\Observability\FlowTelemetry;
 * use KaririCode\Observability\Core\Logging\StructuredLogger;
 * use KaririCode\Observability\Core\Metrics\MetricRegistry;
 * use KaririCode\Observability\Core\ObservabilityFacade;
 * use KaririCode\Observability\Core\Tracing\Tracer;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 * $metrics = new MetricRegistry();
 * $observability = new ObservabilityFacade(new StructuredLogger(), $metrics, new Tracer());
 * $telemetry = new FlowTelemetry($observability, 'orders.place');
 * $edge = new FlowEdge(
 *     flow: $flow,
 *     decode: static fn(int $quantity): array => ['quantity' => $quantity],
 *     encode: static fn(FlowResult $result): bool => !$result->isRejected(),
 *     observe: $telemetry(...),
 *     observeFailure: $telemetry->failed(...),
 * );
 * $edge->handle(2);
 *
 * assert(count($metrics->collect()->counters) === 1);     // flow.runs
 * assert(count($metrics->collect()->histograms) === 2);   // flow and stage durations
 * ```
 *
 * References: ADR-016, ADR-022, ADR-024; ARFA 1.3 §10; OpenTelemetry
 * semantic conventions, "Recording errors".
 *
 * @see https://github.com/KaririCode-PHP/observability
 * @see https://opentelemetry.io/docs/specs/semconv/general/recording-errors/
 *
 * @api
 */
final readonly class FlowTelemetry
{
    public function __construct(
        private Observability $observability,
        public string $flow,
    ) {}

    public function __invoke(FlowResult $result, mixed $request): void
    {
        $run = $result->run;
        $this->observability->increment(metric: 'flow.runs', labels: ['flow' => $this->flow, 'outcome' => $run === null ? 'rejected' : 'completed']);

        if ($run === null) {
            foreach ($result->errors as $error) {
                $this->observability->increment(metric: 'flow.preparation.errors', labels: ['flow' => $this->flow, 'code' => $error->code]);
            }

            return;
        }

        $this->observability->histogram(metric: 'flow.duration_ms', value: $run->durationMs(), labels: ['flow' => $this->flow]);

        foreach ($run->stages as $stage) {
            $this->observability->histogram(
                metric: 'flow.stage.duration_ms',
                value: $stage->durationMs(),
                labels: ['flow' => $this->flow, 'stage' => $stage->stage, 'outcome' => strtolower($stage->outcome->name)],
            );
        }
    }

    /** Counts a run that threw: the observeFailure closure of the edge. */
    public function failed(Throwable $error, mixed $request): void
    {
        $this->observability->increment(metric: 'flow.runs', labels: ['flow' => $this->flow, 'outcome' => 'failed', 'error.type' => get_debug_type($error)]);
    }
}
