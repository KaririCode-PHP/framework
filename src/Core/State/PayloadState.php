<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

use Closure;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\InvalidMetadataException;
use KaririCode\Framework\Exception\UnhashableDataException;
use Psr\Clock\ClockInterface;

// ── State: PayloadState ──────────────────────────────────────────────
// ARFA's immutable state: the data, its metadata and errors, the
// history of its changes, a version and the hash of the data.
// ─────────────────────────────────────────────────────────────────────

/**
 * Carries prepared data through a pipeline as ARFA 1.3 §4.2 defines it.
 * transform() returns a new state one version higher, records the
 * transition (the hash of the data before and after it and a snapshot
 * of the data after it) under the RetentionPolicy, and leaves this one
 * untouched; withError() adds an error and keeps the version, the hash
 * and the data (Axiom 4.1.3); revertTo() returns a new state with the
 * data of a version the history kept, one version higher, never lower
 * (Algorithm 7). The hash is the SHA-256 of serialize($data), so data
 * PHP cannot serialize (a closure) is refused, and hasIntactHistory()
 * checks the chain those hashes form (Theorem 4.4.5). Every instance
 * holds invariants I1 to I4: immutable, versions that only grow, a
 * history no longer than the versions before it, and the hash of the
 * data it carries. The data should be arrays, scalars or readonly
 * objects such as a DPO: an object changed in place breaks the chain,
 * which is how that change shows. Time comes from the PSR-20 clock
 * given to create(), the system clock by default, and every successor
 * reads the same clock. When the retention policy seals snapshots
 * (ARFA 1.3 §12.5), revertTo() and hasIntactHistory() open them first.
 *
 * Preconditions: the data serializes; metadata has non-empty string
 * keys and scalar or null values.
 *
 * Thread-safety: immutable; any number of readers may share a state
 * (ARFA 1.3 Theorem 4.4.1). `$timestamp` is nanoseconds since the Unix
 * epoch, at the microsecond precision PHP reads the wall clock with.
 *
 * Side effects: reads the clock; serialize() runs __serialize() on
 * objects in the data.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $state = PayloadState::create(['total' => 990]);
 * $next = $state->transform(static fn(array $order): array => ['total' => $order['total'] + 500]);
 *
 * assert($state->version === 1 && $next->version === 2);
 * $paid = $next->transform(static fn(array $order): array => ['total' => 0]);
 *
 * assert($next->history[0]->inputHash === $state->hash);
 * assert($paid->revertTo(2)?->data === ['total' => 1490]);
 * assert($paid->revertTo(1) === null);   // version 1 has no transition: keep $state itself
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.1, §4.2 (Algorithm 7), §4.4
 * (Theorems 4.4.1, 4.4.4, 4.4.5), §12.2, §12.5; Spec V4.3.3 §5.2, §12.
 *
 * @api
 */
final readonly class PayloadState
{
    /**
     * @param array<string, scalar|null> $metadata
     * @param list<ProcessingError> $errors
     * @param list<StateTransition> $history
     */
    private function __construct(
        public mixed $data,
        public array $metadata,
        public array $errors,
        public array $history,
        public RetentionPolicy $retention,
        public int $version,
        public int $timestamp,
        public string $hash,
        private ClockInterface $clock,
    ) {}

    /**
     * Version 1: the prepared data, its hash, no history and no errors.
     *
     * @param array<array-key, mixed> $metadata protocol context and correlation ids
     * @param ClockInterface|null $clock the clock this state and its successors read; the system clock when null
     *
     * @throws FlowConfigurationException 9330 for a metadata entry that is not a non-empty string key with a scalar or null value
     * @throws FlowException 9332 when the data does not serialize
     */
    public static function create(mixed $data, ?RetentionPolicy $retention = null, array $metadata = [], ?ClockInterface $clock = null): self
    {
        $clock ??= new SystemClock();

        return new self(
            data: $data,
            metadata: self::metadata($metadata),
            errors: [],
            history: [],
            retention: $retention ?? RetentionPolicy::full(),
            version: 1,
            timestamp: self::nanoseconds($clock),
            hash: self::hashOf($data),
            clock: $clock,
        );
    }

    // ── Operations ───────────────────────────────────────────────────────

    /**
     * The next version: the data `$transformer` returns, with the
     * transition kept as the retention policy says.
     *
     * @param Closure $transformer fn(mixed $data): mixed, receives this data and returns the next; it changes no object in place
     *
     * @throws FlowException 9332 when the next data does not serialize
     */
    public function transform(Closure $transformer): self
    {
        return $this->successor($transformer($this->data), null);
    }

    /** The same data, version and hash with one more error. */
    public function withError(ProcessingError $error): self
    {
        return new self(
            data: $this->data,
            metadata: $this->metadata,
            errors: [...$this->errors, $error],
            history: $this->history,
            retention: $this->retention,
            version: $this->version,
            timestamp: $this->timestamp,
            hash: $this->hash,
            clock: $this->clock,
        );
    }

    /**
     * A new state, one version higher, with the data of `$version`; null
     * when the history did not keep that version. Version 1 has no
     * transition, so keep the first state itself to go back to it. A
     * sealed snapshot is opened first.
     *
     * @throws FlowException 9332 when the kept snapshot no longer serializes
     */
    public function revertTo(int $version): ?self
    {
        /** @var StateTransition|null $target Psalm 6.19 types array_find() as mixed, not as a value of the array or null (E-077). */
        $target = array_find($this->history, static fn(StateTransition $transition): bool => $transition->version === $version);

        return $target === null ? null : $this->successor($this->retention->open($target->snapshot), $version);
    }

    /**
     * The same state with an empty history, to purge snapshots that hold
     * personal data once they are no longer needed (ARFA 1.3 §12.5).
     */
    public function withoutHistory(): self
    {
        return new self(
            data: $this->data,
            metadata: $this->metadata,
            errors: $this->errors,
            history: [],
            retention: $this->retention,
            version: $this->version,
            timestamp: $this->timestamp,
            hash: $this->hash,
            clock: $this->clock,
        );
    }

    // ── Queries ──────────────────────────────────────────────────────────

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /**
     * Whether the current data still matches its hash, every snapshot still hashes to its transition, each
     * transition that follows the one before it starts from that one's
     * hash, and the newest one, when it made this version, ends at this
     * hash. Under full retention that is the whole chain of Theorem
     * 4.4.5; the other policies leave gaps it does not cross. Sealed
     * snapshots are opened before they are hashed.
     *
     * @throws FlowException 9332 when current data or a snapshot no longer serializes
     */
    public function hasIntactHistory(): bool
    {
        $previous = null;

        foreach ($this->history as $transition) {
            if ($transition->outputHash !== self::hashOf($this->retention->open($transition->snapshot))) {
                return false;
            }

            if ($previous !== null && $transition->version === $previous->version + 1 && $transition->inputHash !== $previous->outputHash) {
                return false;
            }

            $previous = $transition;
        }

        if ($previous !== null && $previous->version === $this->version && $previous->outputHash !== $this->hash) {
            return false;
        }

        return self::hashOf($this->data) === $this->hash;
    }

    // ── Hashing and time ─────────────────────────────────────────────────

    /**
     * The state one version higher holding `$data`, with its transition
     * kept as the retention policy says; `$targetVersion` marks a
     * reversion.
     *
     * @throws FlowException 9332
     */
    private function successor(mixed $data, ?int $targetVersion): self
    {
        $hash = self::hashOf($data);
        $now = self::nanoseconds($this->clock);
        $transition = new StateTransition(
            version: $this->version + 1,
            timestamp: $now,
            inputHash: $this->hash,
            outputHash: $hash,
            snapshot: $data,
            targetVersion: $targetVersion,
        );

        return new self(
            data: $data,
            metadata: $this->metadata,
            errors: $this->errors,
            history: $this->retention->retain($this->history, $transition),
            retention: $this->retention,
            version: $this->version + 1,
            timestamp: $now,
            hash: $hash,
            clock: $this->clock,
        );
    }

    /** @throws FlowException 9332 */
    private static function hashOf(mixed $data): string
    {
        try {
            return hash('sha256', serialize($data));
        } catch (\Exception $error) {
            throw UnhashableDataException::forState($error);
        }
    }

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @return array<string, scalar|null>
     *
     * @throws FlowConfigurationException 9330
     */
    private static function metadata(array $metadata): array
    {
        $valid = [];

        /** @var mixed $value Psalm reports a mixed assignment that no @var declares (E-077); metadata can hold anything until it is checked. */
        foreach ($metadata as $key => $value) {
            if (!is_string($key) || $key === '' || !(is_scalar($value) || $value === null)) {
                throw InvalidMetadataException::entry(is_string($key) ? $key : '#' . $key);
            }

            $valid[$key] = $value;
        }

        return $valid;
    }

    /** Nanoseconds since the Unix epoch, at the microsecond precision PHP reads the wall clock with. */
    private static function nanoseconds(ClockInterface $clock): int
    {
        return (int) $clock->now()->format('Uu') * 1000;
    }
}
