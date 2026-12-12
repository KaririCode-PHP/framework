<?php

declare(strict_types=1);

namespace KaririCode\Framework\State;

use Closure;
use KaririCode\Framework\Exception\ConfigurationException;

// ── State: RetentionPolicy ───────────────────────────────────────────
// How much history a state keeps, so its memory cost is chosen, not
// suffered.
// ─────────────────────────────────────────────────────────────────────

/**
 * Decides which transitions a PayloadState's history keeps, after each
 * change, as ARFA 1.3 §4.2.1 defines the policy: full() keeps every
 * transition and with it the whole hash chain; bounded($last) keeps the
 * most recent ones, so memory stays O(last × data) on long flows;
 * sampled($keep) keeps the transitions its predicate accepts; disabled()
 * keeps none. A snapshot is a whole copy of the data (PHP shares arrays
 * copy-on-write until one is written), so the policy is the knob that
 * trades audit depth for memory, and revertTo() reaches only what it
 * kept (Algorithm 7).
 *
 * Preconditions: bounded() keeps at least one transition; the sampled
 * predicate is pure and returns a bool.
 *
 * Thread-safety: immutable; the predicate should hold no state.
 *
 * Side effects: none, besides whatever the sampled predicate does.
 *
 * Example:
 *
 *     $policy = RetentionPolicy::bounded(10);
 *     $state = PayloadState::create(data: $order, retention: $policy);
 *     // after 50 transforms: $state->version === 51, count($state->history) === 10
 *
 * References: ADR-015; ARFA 1.3 §4.2.1, §4.2.2 (invariant I3), §4.2.4,
 * §12.5, §13.4.
 *
 * @experimental
 */
final readonly class RetentionPolicy
{
    /** @param (Closure(StateTransition): bool)|null $keep the Sampled predicate */
    private function __construct(
        public RetentionMode $mode,
        public int $limit,
        public ?Closure $keep,
    ) {}

    public static function full(): self
    {
        return new self(mode: RetentionMode::Full, limit: 0, keep: null);
    }

    /** @throws ConfigurationException 9331 when $last is below 1 */
    public static function bounded(int $last): self
    {
        return $last >= 1 ? new self(mode: RetentionMode::Bounded, limit: $last, keep: null) : throw ConfigurationException::invalidRetention();
    }

    /** @param Closure(StateTransition): bool $keep receives each new transition; true keeps it */
    public static function sampled(Closure $keep): self
    {
        return new self(mode: RetentionMode::Sampled, limit: 0, keep: $keep);
    }

    public static function disabled(): self
    {
        return new self(mode: RetentionMode::Disabled, limit: 0, keep: null);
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
            RetentionMode::Full => [...$history, $transition],
            RetentionMode::Bounded => array_slice([...$history, $transition], -$this->limit),
            RetentionMode::Sampled => $this->sample($history, $transition),
            RetentionMode::Disabled => [],
        };
    }

    /**
     * @param list<StateTransition> $history
     *
     * @return list<StateTransition>
     */
    private function sample(array $history, StateTransition $transition): array
    {
        $keep = $this->keep;

        return $keep !== null && $keep($transition) === true ? [...$history, $transition] : $history;
    }
}
