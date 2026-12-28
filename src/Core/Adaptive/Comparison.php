<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Adaptive;

// ── Adaptive: Comparison ─────────────────────────────────────────────
// How a threshold rule compares a metric with its threshold.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the two conditions of ARFA 1.3 §9.3 that one run can decide:
 * Above (GreaterThan) and Below (LessThan), both strict, so a value equal
 * to the threshold matches neither. The windowed conditions of §9.3
 * (percentiles, error rates, averages over time) need metrics kept
 * across requests, which is level 3 (Full), and are not offered here.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Adaptive\Comparison;
 *
 * assert(Comparison::Above->holds(value: 250.0, threshold: 200.0));
 * assert(!Comparison::Above->holds(value: 200.0, threshold: 200.0));
 * assert(Comparison::Below->holds(value: 150.0, threshold: 200.0));
 * ```
 *
 * References: ADR-015; ARFA 1.3 §9.3, §9.4 (Algorithm 6), §6.5.
 *
 * @api
 */
enum Comparison
{
    case Above;
    case Below;

    public function holds(float $value, float $threshold): bool
    {
        return match ($this) {
            self::Above => $value > $threshold,
            self::Below => $value < $threshold,
        };
    }
}
