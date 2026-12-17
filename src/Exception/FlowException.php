<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Framework\Core\State\PayloadState;
use Throwable;

// ── Exception: FlowException ─────────────────────────────────────────
// State stopped flowing: data with no hash, a stage that failed or
// broke its contract, a validation phase that returned the wrong kind.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised while state moves through the ARFA core: data PHP cannot
 * serialize, so it has no SHA-256 (9332); a stage that failed under a
 * strategy that halts (9343); a stage that returned something other than
 * a PayloadState (9344); a validation phase that returns something other
 * than a list of PreparationError or a ValidationResult (9350). When a stage fails, `$state` is
 * the state at that point with the stage's error added, as ARFA 1.3
 * §4.3.2 asks of a FailFast pipeline, and the stage's own exception is
 * the previous one; the message names the stage only, never its data or
 * the previous message (Spec V4.3.3 E-047).
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure; `$state` is
 * immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $pipeline->run($state);
 *     } catch (FlowException $e) {
 *         $e->state?->errors;  // the stage's ProcessingError, last
 *         $e->getPrevious();   // what the stage threw
 *     }
 *
 * References: ADR-012; ADR-015; ARFA 1.3 §4.2.2 (invariant I4), §4.3.2;
 * kariricode/contract ADR-005 (Runtime family).
 *
 * @api
 */
final class FlowException extends RuntimeException implements FrameworkException
{
    private function __construct(
        FrameworkCode $code,
        string $message,
        public readonly ?PayloadState $state = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function unhashableData(Throwable $previous): self
    {
        return new self(
            code: FrameworkCode::UnhashableData,
            message: 'The data of a state must serialize for its SHA-256 hash (ARFA 1.3 invariant I4); keep closures and resources out of it.',
            previous: $previous,
        );
    }

    /** @param PayloadState $state the state with the stage's error added */
    public static function stageFailed(string $stage, PayloadState $state, Throwable $previous): self
    {
        return new self(
            code: FrameworkCode::StageFailed,
            message: 'The stage ' . self::quote($stage) . ' failed and the pipeline halted; the error is the last one of the state.',
            state: $state,
            previous: $previous,
        );
    }

    public static function notAState(string $stage, string $type): self
    {
        return new self(
            FrameworkCode::NotAState,
            'The stage ' . self::quote($stage) . " returned {$type}, not a KaririCode\\Framework\\Core\\State\\PayloadState.",
        );
    }

    /** @param string $found what the validation phase returned instead, as a type and, for a list, a position */
    public static function notAPreparationError(string $found): self
    {
        return new self(
            FrameworkCode::NotAPreparationError,
            "The validation phase returns a list of KaririCode\\Framework\\Core\\Preparation\\PreparationError or a KaririCode\\Contract\\Result\\ValidationResult, not {$found}.",
        );
    }
}
