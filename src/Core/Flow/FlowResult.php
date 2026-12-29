<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Flow;

use KaririCode\Framework\Core\Adaptive\AdaptationAction;
use KaririCode\Framework\Core\Pipeline\PipelineRun;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Framework\Core\Preparation\PreparationError;

// ── Flow: FlowResult ─────────────────────────────────────────────────
// What one input became: the rejection, or the run, its adaptations and
// the flow for the next input.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returned by Flow::run(). A rejected input has its PreparationErrors and
 * no run: no state was ever created for it (ARFA 1.3 §3.5). A completed
 * one has its PipelineRun, with the final state and the measurements,
 * and the actions adaptive control took after it. `$next` is the flow to
 * run the next input with: the same flow, or one whose pipeline the
 * rules reconfigured, so adaptation is carried forward as a value and
 * never as shared mutable state (ARFA 1.3 §3.4.2, Spec V4.3.3 §12).
 *
 * Since 6.3.0 it is kariricode/contract's ValidationResult: `$isValid` is
 * false for a rejected input, and `$errors` holds its PreparationErrors,
 * which are the contract's ValidationErrors. kariricode/exception's
 * Failure::invalid($result) turns a rejection into the failure every
 * protocol package of the ecosystem encodes, from a problem details body
 * to a gRPC status (Specification ADR-001, ADR-023).
 *
 * Preconditions: built through rejected() or completed().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 *
 * $result = $flow->run(['quantity' => 0]);
 *
 * assert($result->isRejected() && $result->run === null);
 * assert($result->errors[0]->field === 'quantity');
 * assert($result->next === $flow);   // the flow to run the next input with
 * ```
 *
 * References: ADR-015, ADR-023; ARFA 1.3 §3.3, §3.4.2, §3.5, §9;
 * KaririCode Specification ADR-001.
 *
 * @api
 */
final readonly class FlowResult implements ValidationResult
{
    /** False for a rejected input, whose errors stopped it before the pipeline. */
    public bool $isValid;

    /**
     * @param list<PreparationError> $errors
     * @param list<AdaptationAction> $actions
     */
    private function __construct(
        public ?PipelineRun $run,
        public array $errors,
        public array $actions,
        public Flow $next,
    ) {
        $this->isValid = $run !== null;
    }

    /** @param non-empty-list<PreparationError> $errors */
    public static function rejected(array $errors, Flow $next): self
    {
        return new self(run: null, errors: $errors, actions: [], next: $next);
    }

    /** @param list<AdaptationAction> $actions */
    public static function completed(PipelineRun $run, array $actions, Flow $next): self
    {
        return new self(run: $run, errors: [], actions: $actions, next: $next);
    }

    public function isRejected(): bool
    {
        return $this->run === null;
    }
}
