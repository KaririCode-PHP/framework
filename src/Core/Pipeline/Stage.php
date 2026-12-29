<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Pipeline;

use Closure;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\InvalidStageNameException;

// ── Pipeline: Stage ──────────────────────────────────────────────────
// One named processor of a pipeline: a function from state to state.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names one processor of ARFA 1.3 §4.3.1, `process :: PayloadState →
 * PayloadState`, as a closure, so a stage needs no interface and any
 * function, invokable or component method fits. state() receives the
 * whole state and returns the next one, so it can add errors or read the
 * metadata; data() receives only the data and returns the next data,
 * which becomes one more version through transform(). The name is the
 * stage's identity in errors, in the run's measurements
 * (`processor.{name}.duration`) and in adaptive rules, so it keeps to an
 * alphabet that is safe in a metric name.
 *
 * Preconditions: the name is 1 to 64 characters of a–z, 0–9, ".", "_"
 * and "-", starting with a letter or a digit.
 *
 * Thread-safety: immutable; the closure should hold no state that one
 * run leaves to the next.
 *
 * Side effects: whatever the closure does when the pipeline runs it.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 *
 * $total = Stage::data('total', static fn(array $order): array
 *     => [...$order, 'total' => array_sum($order['items'])]);
 * $audit = Stage::state('audit', static fn(PayloadState $state): PayloadState => $state);
 *
 * $run = (new StatePipeline([$total, $audit]))->run(PayloadState::create(['items' => [990, 500]]));
 *
 * assert($run->state->data['total'] === 1490);
 * ```
 *
 * References: ADR-015; ARFA 1.3 §4.1 (Axiom 4.1.2), §4.3.1, §9.2.
 *
 * @api
 */
final readonly class Stage
{
    private const string NAME = '/\A[a-z0-9][a-z0-9._-]{0,63}\z/';

    /** @param Closure(PayloadState): mixed $step returns the next state; the pipeline refuses anything else (9344) */
    private function __construct(
        public string $name,
        public Closure $step,
    ) {}

    /**
     * @param Closure(PayloadState): mixed $step receives the state and returns the next one
     *
     * @throws FlowConfigurationException 9340 for a name outside the alphabet
     */
    public static function state(string $name, Closure $step): self
    {
        return new self(self::name($name), $step);
    }

    /**
     * @param Closure $transform fn(mixed $data): mixed, receives the data and returns the next data
     *
     * @throws FlowConfigurationException 9340 for a name outside the alphabet
     */
    public static function data(string $name, Closure $transform): self
    {
        return new self(self::name($name), static fn(PayloadState $state): PayloadState => $state->transform($transform));
    }

    /** @throws FlowConfigurationException 9340 */
    private static function name(string $name): string
    {
        return preg_match(self::NAME, $name) === 1 ? $name : throw InvalidStageNameException::malformed();
    }
}
