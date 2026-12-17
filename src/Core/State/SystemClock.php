<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

// ── State: SystemClock ───────────────────────────────────────────────
// The wall clock a state reads when the application passes none.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the system's wall clock through PSR-20, the clock
 * PayloadState::create() uses when the application passes none: each
 * call returns the current time, at the microsecond precision PHP reads
 * the wall clock with. An application passes its own ClockInterface to
 * freeze or shift time in tests and replays.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless; one instance serves any number of states.
 *
 * Side effects: reads the system clock.
 *
 * Example:
 *
 *     $state = PayloadState::create(data: $order, clock: new SystemClock());
 *     // $state->timestamp: nanoseconds since the Unix epoch, microsecond precision
 *
 * References: ADR-015; PSR-20; ARFA 1.3 §4.2.1.
 *
 * @internal
 */
final readonly class SystemClock implements ClockInterface
{
    #[\Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
