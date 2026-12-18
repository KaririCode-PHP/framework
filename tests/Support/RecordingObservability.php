<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Contract\Span;
use KaririCode\Observability\Core\Tracing\SpanContext;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\Observability\Enum\SpanKind;
use LogicException;
use Override;

/** kariricode/observability's facade, recording each metric call as [kind, name, value, labels]. */
final class RecordingObservability implements Observability
{
    /** @var list<array{string, string, float, array<string, string>}> */
    public array $metrics = [];

    #[Override]
    public function log(LogLevel $level, string $message, array $context = []): void {}

    #[Override]
    public function increment(string $metric, float $value = 1.0, array $labels = []): void
    {
        $this->metrics[] = ['increment', $metric, $value, $labels];
    }

    #[Override]
    public function gauge(string $metric, float $value, array $labels = []): void
    {
        $this->metrics[] = ['gauge', $metric, $value, $labels];
    }

    #[Override]
    public function histogram(string $metric, float $value, array $labels = []): void
    {
        $this->metrics[] = ['histogram', $metric, $value, $labels];
    }

    #[Override]
    public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, Span|SpanContext|null $parent = null): Span
    {
        throw new LogicException('The adapters record metrics, not spans.');
    }

    #[Override]
    public function activeSpan(): ?Span
    {
        return null;
    }

    #[Override]
    public function flush(): void {}

    #[Override]
    public function shutdown(): void {}
}
