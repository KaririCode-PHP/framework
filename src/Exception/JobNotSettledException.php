<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: JobNotSettledException ────────────────────────────────
// A queue edge whose encoder answers instead of settling the job (code
// 9374).
// ─────────────────────────────────────────────────────────────────────

/**
 * The encoder of the FlowEdge a FlowJobHandler serves answered with
 * something other than null. A job answers no one, so an answer may be a
 * rejection the encoder returned instead of throwing, and dropping it
 * would complete a job whose input the flow refused. The application wrote
 * the encoder, so only a change of its code fixes it (E-076);
 * FlowJobHandler::settle() is the encoder that settles right, and
 * FlowJobHandler::forFlow() builds the edge with it. FlowJobHandler throws
 * it as the cause of kariricode/queue's PermanentFailureException, so the
 * queue does not run the flow again.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9374
 * (FrameworkCode::JobNotSettled). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * ConfigurationException, so a catch of that name takes it with the other
 * failures of its block.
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
 *     (new FlowJobHandler($edgeThatEncodesAnArray))->handle($job, $envelope);   // PermanentFailureException QU_4023, caused by JobNotSettledException FW_9374
 *
 * References: ADR-025; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class JobNotSettledException extends ConfigurationBase implements ConfigurationException
{
    /** What the encoder answered with instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::JobNotSettled, message: $message);
    }

    public static function fromEncoder(string $type): self
    {
        $failure = new self('The encoder of a queue edge settles the job with null or throws, and never answers with ' . $type . '.');
        $failure->type = $type;

        return $failure;
    }
}
