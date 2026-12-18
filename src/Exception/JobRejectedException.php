<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Framework\Core\Preparation\PreparationError;

// ── Exception: JobRejectedException ──────────────────────────────────
// A queue job whose input the flow's preparation rejected (code 9371).
// ─────────────────────────────────────────────────────────────────────

/**
 * The preparation of the flow a FlowJobHandler serves rejected the input
 * of a job. The producer of the job sent it, so the family is Validation.
 * FlowJobHandler::settle() throws it as the cause of kariricode/queue's
 * PermanentFailureException, so the queue sends the job to the
 * dead-letter queue at once; an encoder of its own that throws it bare
 * leaves the choice to the queue's RetryMiddleware, which does not retry
 * Validation either. The job's identifier and the errors are typed data;
 * the message repeats neither (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Validation failure, code FW_9371
 * (FrameworkCode::JobRejected). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 *     FlowJobHandler::settle($rejectedResult, $delivery);   // PermanentFailureException QU_4023, caused by JobRejectedException FW_9371
 *
 * References: ADR-022; kariricode/queue ADR-018; KaririCode Specification
 * 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class JobRejectedException extends ValidationException implements FrameworkException
{
    /** The job, by its identifier. */
    public private(set) string $jobId = '';

    /** @var list<PreparationError> What the preparation rejected. */
    public private(set) array $errors = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::JobRejected, message: $message);
    }

    /** @param list<PreparationError> $errors */
    public static function byFlow(string $jobId, array $errors): self
    {
        $failure = new self('The preparation of the flow rejected the input of the job; the errors are data.');
        $failure->jobId = $jobId;
        $failure->errors = $errors;

        return $failure;
    }
}
