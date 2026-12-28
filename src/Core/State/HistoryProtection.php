<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

use Closure;

// ── State: HistoryProtection ─────────────────────────────────────────
// How a history seals the snapshots it keeps and opens them again.
// ─────────────────────────────────────────────────────────────────────

/**
 * Seals the snapshots a history keeps and opens them again, which is how
 * an application meets ARFA 1.3 §12.5: `$seal` encrypts the sensitive
 * fields of a snapshot before the history keeps it, and `$unseal`
 * decrypts them when revertTo() or hasIntactHistory() reads the snapshot
 * back. The functions come from the application, with its keys and its
 * library (ext-sodium, a KMS, an HSM), so the package takes no
 * cryptographic dependency. A key kept per entity also purges that
 * entity's histories: once the key is deleted, its snapshots no longer
 * open (crypto-shredding).
 *
 * Preconditions: `$unseal` undoes `$seal`, so the opened snapshot
 * serializes to the bytes the data had, array keys in the same order
 * (array_replace() keeps it; `+` does not); both return a value or
 * throw, never a partial result.
 *
 * Thread-safety: immutable; the functions should hold no state of their
 * own.
 *
 * Side effects: whatever the functions do.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\HistoryProtection;
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 *
 * // base64 only shows where the application's cipher goes
 * $protection = new HistoryProtection(
 *     seal: static fn(array $data): array => ['email' => base64_encode($data['email'])],
 *     unseal: static fn(array $data): array => ['email' => base64_decode($data['email'])],
 * );
 * $state = PayloadState::create(
 *     ['email' => 'ana@shop.test'],
 *     RetentionPolicy::full()->sealedWith($protection),
 * )->transform(static fn(array $data): array => ['email' => 'bia@shop.test']);
 *
 * assert($state->history[0]->snapshot['email'] !== 'bia@shop.test');
 * assert($state->hasIntactHistory());
 * ```
 *
 * References: ADR-015; ARFA 1.3 §12.5.
 *
 * @api
 */
final readonly class HistoryProtection
{
    /**
     * @param Closure $seal fn(mixed $snapshot): mixed, applied to each snapshot before the history keeps it
     * @param Closure $unseal fn(mixed $sealed): mixed, the inverse of `$seal`
     */
    public function __construct(
        public Closure $seal,
        public Closure $unseal,
    ) {}
}
