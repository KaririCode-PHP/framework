<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use DateTimeImmutable;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\State\RetentionPolicy;
use Throwable;

/** A flow that accepts any input and whose one stage, `charge`, throws `$cause` under FailFast. */
final class FailingFlow
{
    public static function throwing(Throwable $cause): Flow
    {
        return new Flow(
            preparation: new Preparation(
                sanitize: static fn(mixed $raw): mixed => $raw,
                validate: static fn(mixed $clean): array => [],
                transform: static fn(mixed $clean): mixed => $clean,
                construct: static fn(mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline(stages: [Stage::data('charge', static fn(mixed $data): mixed => throw $cause)], strategy: ErrorStrategy::FailFast),
            retention: RetentionPolicy::disabled(),
            clock: new FrozenClock(new DateTimeImmutable('@1000000000')),
        );
    }
}
