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
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowEdge;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Exception\JobNotSettledException;
 * use KaririCode\Framework\Integration\Queue\FlowJobHandler;
 * use KaririCode\Framework\Integration\Queue\QueueDelivery;
 * use KaririCode\Queue\Contract\Job;
 * use KaririCode\Queue\Core\JobEnvelope;
 * use KaririCode\Queue\Core\JobIdentifier;
 * use KaririCode\Queue\Exception\PermanentFailureException;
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
 * $job = new class implements Job {
 *     public int $quantity = 0;
 * };
 * $envelope = new JobEnvelope(
 *     $job,
 *     new JobIdentifier('0190b6f2-1c4e-7a31-9d2b-5f0c8e7a4b10'),
 *     new DateTimeImmutable('2026-01-01'),
 * );
 * $edge = new FlowEdge(
 *     flow: $flow,
 *     decode: static fn(QueueDelivery $delivery): array => ['quantity' => 1],
 *     encode: static fn(FlowResult $result): array => [],   // a job answers no one: return null
 * );
 *
 * try {
 *     (new FlowJobHandler($edge))->handle($job, $envelope);
 * } catch (PermanentFailureException $refused) {
 *     assert($refused->getPrevious() instanceof JobNotSettledException);
 * }
 * assert(isset($refused));
 * ```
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
