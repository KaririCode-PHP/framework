<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

// ── State: StateTransition ───────────────────────────────────────────
// One entry of a state's history: the hashes around a change and the
// data it produced.
// ─────────────────────────────────────────────────────────────────────

/**
 * Records one data change of a PayloadState, as ARFA 1.3 §4.2.1 defines
 * a StateTransition: the version the change produced, when, the SHA-256
 * of the data before it and after it, and a snapshot of the data after
 * it, so revertTo() reads an old version in O(1) once found instead of
 * replaying anything. A reversion is the same record with
 * `$targetVersion` set: the version whose data it restored (the
 * ReversionTransition of ARFA). `$timestamp` is nanoseconds since the
 * Unix epoch, read from the state's PSR-20 clock. When the retention
 * policy seals snapshots (ARFA 1.3 §12.5), the history keeps the record
 * with `$snapshot` in its sealed form, and the hashes are those of the
 * data before sealing.
 *
 * Preconditions: built by PayloadState; the hashes are 64 lowercase
 * hexadecimal digits.
 *
 * Thread-safety: immutable, as far as the snapshot is: objects inside it
 * should be readonly, or a change to them shows as a broken hash chain.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $state = PayloadState::create(990);
 * $next = $state->transform(static fn(int $cents): int => $cents + 500);
 * $transition = $next->history[0];
 *
 * assert($transition->version === 2 && $transition->snapshot === 1490);
 * assert($transition->inputHash === $state->hash && $transition->outputHash === $next->hash);
 * assert(!$transition->isReversion());
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.2.1, §4.2.3 (Algorithm 7), §4.4
 * (Theorem 4.4.5).
 *
 * @api
 */
final readonly class StateTransition
{
    public function __construct(
        public int $version,
        public int $timestamp,
        public string $inputHash,
        public string $outputHash,
        public mixed $snapshot,
        public ?int $targetVersion = null,
    ) {}

    public function isReversion(): bool
    {
        return $this->targetVersion !== null;
    }
}
