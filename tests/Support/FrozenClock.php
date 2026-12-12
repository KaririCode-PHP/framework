<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A PSR-20 clock of the suites that always answers the same time, so a
 * state's timestamps are exact.
 */
final readonly class FrozenClock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now) {}

    #[\Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
