<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use Exception;
use KaririCode\Exception\Category;
use KaririCode\Exception\RuntimeException;
use KaririCode\Framework\Core\State\PayloadState;
use Throwable;

// ── Exception: StageFailedException ──────────────────────────────────
// A stage that failed and halted the pipeline (code 9343).
// ─────────────────────────────────────────────────────────────────────

/**
 * A stage failed and the pipeline halted. The state holds the error as its
 * last one; the failure of the stage is the previous exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Runtime failure, code FW_9343
 * (FrameworkCode::StageFailed). Its private constructor fixes the code;
 * each named constructor states one rule. It implements FlowException, so
 * a catch of that name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Exception\StageFailedException;
 *
 * $pipeline = new StatePipeline([
 *     Stage::data('charge', static fn(int $cents): int
 *         => throw new RuntimeException('Gateway down.')),
 * ]);
 *
 * try {
 *     $pipeline->run(PayloadState::create(990));
 * } catch (StageFailedException $refused) {
 *     assert($refused->stage === 'charge'
 *         && $refused->state?->errors[0]->message === 'Gateway down.');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019, ADR-026.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class StageFailedException extends RuntimeException implements FlowException
{
    /** The stage, by its name. */
    public private(set) string $stage = '';

    /** The state when the pipeline halted, with the error as its last one. */
    public private(set) ?PayloadState $state = null;

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: FrameworkCode::StageFailed, message: $message, previous: $previous);
    }

    /**
     * What a halted run throws: a refusal, an exception whose family is the
     * caller's fault, as it is, and any other one as the cause of this
     * failure (ADR-026).
     */
    public static function unlessRefused(string $stage, PayloadState $state, Exception $error): Exception
    {
        return Category::of($error)->isClientFault() ? $error : self::halted(stage: $stage, state: $state, previous: $error);
    }

    public static function halted(string $stage, PayloadState $state, Throwable $previous): self
    {
        $failure = new self('The stage ' . self::quote($stage) . ' failed and the pipeline halted; the error is the last one of the state.', $previous);
        $failure->stage = $stage;
        $failure->state = $state;

        return $failure;
    }
}
