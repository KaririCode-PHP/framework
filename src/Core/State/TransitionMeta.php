<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

// ── State: TransitionMeta ────────────────────────────────────────────
// What the Sampled retention predicate may see of a transition.
// ─────────────────────────────────────────────────────────────────────

/**
 * Describes a transition to the Sampled retention predicate with the
 * fields ARFA 1.3 §4.2.1 gives it: the version the transition produced,
 * when it happened, and whether it is a reversion. The data and its
 * hashes stay out, so what a history keeps depends on its structure and
 * never on the content it keeps.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Core\State\TransitionMeta;
 *
 * $state = PayloadState::create(0, RetentionPolicy::sampled(
 *     static fn(TransitionMeta $meta): bool => $meta->isRevert || $meta->version % 2 === 0,
 * ));
 * foreach (range(1, 4) as $step) {
 *     $state = $state->transform(static fn(): int => $step);
 * }
 *
 * assert(array_column($state->history, 'version') === [2, 4]);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.2.1.
 *
 * @api
 */
final readonly class TransitionMeta
{
    /**
     * @param int $version the version the transition produced
     * @param int $timestamp nanoseconds since the Unix epoch, when the transition happened
     * @param bool $isRevert whether the transition restored an earlier version
     */
    public function __construct(
        public int $version,
        public int $timestamp,
        public bool $isRevert,
    ) {}
}
