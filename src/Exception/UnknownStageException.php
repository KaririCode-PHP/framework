<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UnknownStageException ─────────────────────────────────
// A stage to skip that the pipeline does not have (code 9345).
// ─────────────────────────────────────────────────────────────────────

/**
 * A pipeline asked to skip a stage it does not have.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9345
 * (FrameworkCode::UnknownStage). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * FlowConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Exception\UnknownStageException;
 *
 * $pipeline = new StatePipeline([]);
 *
 * try {
 *     $pipeline->skipping('audit');
 * } catch (UnknownStageException $refused) {
 *     assert($refused->stage === 'audit');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class UnknownStageException extends ConfigurationBase implements FlowConfigurationException
{
    /** The stage, by its name. */
    public private(set) string $stage = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::UnknownStage, message: $message);
    }

    public static function toSkip(string $stage): self
    {
        $failure = new self('The pipeline has no stage ' . self::quote($stage) . ' to skip.');
        $failure->stage = $stage;

        return $failure;
    }
}
