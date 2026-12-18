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
 *     $result = $flow->run($input);
 *     if ($result->isRejected()) {
 *         return $encoder->errors($result->errors);
 *     }
 *     $flow = $result->next; // the next input runs with any adaptation in force
 *     $problem = $problems->encode(Failure::invalid($result)); // a rejection on any protocol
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
