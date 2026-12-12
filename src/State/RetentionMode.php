<?php

declare(strict_types=1);

namespace KaririCode\Framework\State;

// ── State: RetentionMode ─────────────────────────────────────────────
// Which transitions a state's history keeps.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names the four retention strategies of ARFA 1.3 §4.2.1: Full keeps
 * every transition, Bounded the most recent ones, Sampled those its
 * predicate accepts, Disabled none, while the version still grows. Only
 * Full keeps the hash chain of Theorem 4.4.5 whole.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     RetentionPolicy::bounded(5)->mode === RetentionMode::Bounded;
 *
 * References: ADR-015; ARFA 1.3 §4.2.1, §4.2.2 (invariant I3), §13.4.
 *
 * @experimental
 */
enum RetentionMode
{
    case Full;
    case Bounded;
    case Sampled;
    case Disabled;
}
