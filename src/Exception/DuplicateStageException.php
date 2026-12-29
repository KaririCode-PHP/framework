<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DuplicateStageException ───────────────────────────────
// A stage listed twice (code 9341).
// ─────────────────────────────────────────────────────────────────────

/**
 * Two stages of a pipeline with one name: each stage runs once per
 * pipeline run.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9341
 * (FrameworkCode::DuplicateStage). Its private constructor fixes the code;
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
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Exception\DuplicateStageException;
 *
 * $validate = Stage::data('validate', static fn(array $order): array => $order);
 *
 * try {
 *     new StatePipeline([$validate, $validate]);
 * } catch (DuplicateStageException $refused) {
 *     assert($refused->stage === 'validate');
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
final class DuplicateStageException extends ConfigurationBase implements FlowConfigurationException
{
    /** The stage, by its name. */
    public private(set) string $stage = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::DuplicateStage, message: $message);
    }

    public static function listedTwice(string $stage): self
    {
        $failure = new self('The stage ' . self::quote($stage) . ' is listed twice; each stage runs once per pipeline run.');
        $failure->stage = $stage;

        return $failure;
    }
}
