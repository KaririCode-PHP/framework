<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

use Closure;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\InvalidRetentionException;

// ── State: RetentionPolicy ───────────────────────────────────────────
// How much history a state keeps, so its memory cost is chosen, not
// suffered.
// ─────────────────────────────────────────────────────────────────────

/**
 * Decides which transitions a PayloadState's history keeps, after each
 * change, as ARFA 1.3 §4.2.1 defines the policy: full() keeps every
 * transition and with it the whole hash chain; bounded($last) keeps the
 * most recent ones, so memory stays O(last × data) on long flows;
 * sampled($keep) keeps the transitions its predicate accepts, judged on
 * a TransitionMeta, never on the data; disabled() keeps none. A snapshot
 * is a whole copy of the data (PHP shares arrays copy-on-write until one
 * is written), so the policy is the knob that trades audit depth for
 * memory, and revertTo() reaches only what it kept (Algorithm 7).
 * sealedWith() returns the same policy sealing every snapshot it keeps
 * with a HistoryProtection, so sensitive fields are stored encrypted
 * (ARFA 1.3 §12.5); open() turns a kept snapshot back into the data.
 *
 * Preconditions: bounded() keeps at least one transition; the sampled
 * predicate is pure and returns a bool.
 *
 * Thread-safety: immutable; the predicate and the protection's functions
 * should hold no state.
 *
 * Side effects: none, besides whatever the sampled predicate and the
 * protection's functions do.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 *
 * $state = PayloadState::create(0, RetentionPolicy::bounded(2));
 * foreach (range(1, 5) as $paid) {
 *     $state = $state->transform(static fn(int $total): int => $total + $paid);
 * }
 *
 * assert($state->version === 6 && count($state->history) === 2);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.2.1, §4.2.2 (invariant I3), §4.2.4,
 * §12.5, §13.4.
 *
 * @api
 */
final readonly class RetentionPolicy
{
    /** @param (Closure(TransitionMeta): bool)|null $keep the Sampled predicate */
    private function __construct(
        public RetentionMode $mode,
        public int $limit,
        public ?Closure $keep,
        public ?HistoryProtection $protection = null,
    ) {}

    public static function full(): self
    {
        return new self(mode: RetentionMode::Full, limit: 0, keep: null);
    }

    /** @throws FlowConfigurationException 9331 when $last is below 1 */
    public static function bounded(int $last): self
    {
        return $last >= 1 ? new self(mode: RetentionMode::Bounded, limit: $last, keep: null) : throw InvalidRetentionException::belowOne();
    }

    /** @param Closure(TransitionMeta): bool $keep receives the metadata of each new transition; true keeps it */
    public static function sampled(Closure $keep): self
    {
        return new self(mode: RetentionMode::Sampled, limit: 0, keep: $keep);
    }

    public static function disabled(): self
    {
        return new self(mode: RetentionMode::Disabled, limit: 0, keep: null);
    }

    /** The same policy, sealing every snapshot it keeps with `$protection` (ARFA 1.3 §12.5). */
    public function sealedWith(HistoryProtection $protection): self
    {
        return new self(mode: $this->mode, limit: $this->limit, keep: $this->keep, protection: $protection);
    }

    /**
     * The history to keep once `$transition` happened.
     *
     * @param list<StateTransition> $history
     *
     * @return list<StateTransition>
     */
    public function retain(array $history, StateTransition $transition): array
    {
        return match ($this->mode) {
            RetentionMode::Full => [...$history, $this->sealed($transition)],
            RetentionMode::Bounded => array_slice([...$history, $this->sealed($transition)], -$this->limit),
            RetentionMode::Sampled => $this->sample($history, $transition),
            RetentionMode::Disabled => [],
        };
    }

    /** The data a kept snapshot holds: the snapshot itself, or the snapshot opened when this policy seals. */
    public function open(mixed $snapshot): mixed
    {
        return $this->protection === null ? $snapshot : PayloadValue::capture(($this->protection->unseal)($snapshot));
    }

    // ── Retention ────────────────────────────────────────────────────────

    /**
     * @param list<StateTransition> $history
     *
     * @return list<StateTransition>
     */
    private function sample(array $history, StateTransition $transition): array
    {
        $keep = $this->keep;
        $meta = new TransitionMeta(version: $transition->version, timestamp: $transition->timestamp, isRevert: $transition->isReversion());

        return $keep !== null && $keep($meta) === true ? [...$history, $this->sealed($transition)] : $history;
    }

    /** `$transition` as the history keeps it: with its snapshot sealed when this policy seals. */
    private function sealed(StateTransition $transition): StateTransition
    {
        if ($this->protection === null) {
            return $transition;
        }

        return new StateTransition(
            version: $transition->version,
            timestamp: $transition->timestamp,
            inputHash: $transition->inputHash,
            outputHash: $transition->outputHash,
            snapshot: PayloadValue::capture(($this->protection->seal)($transition->snapshot)),
            targetVersion: $transition->targetVersion,
        );
    }
}
