<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ErrorHandlerMismatchException ─────────────────────────
// An error strategy and a handler that do not match (code 9342).
// ─────────────────────────────────────────────────────────────────────

/**
 * The Custom error strategy without a handler, or a handler given to the
 * FailFast or Accumulate strategy.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9342
 * (FrameworkCode::ErrorHandlerMismatch). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Framework\Core\Pipeline\ErrorStrategy;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Exception\ErrorHandlerMismatchException;
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * try {
 *     new StatePipeline([], ErrorStrategy::Custom);
 * } catch (ErrorHandlerMismatchException $refused) {
 *     assert($refused->errorCode === FrameworkCode::ErrorHandlerMismatch);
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
final class ErrorHandlerMismatchException extends ConfigurationBase implements FlowConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::ErrorHandlerMismatch, message: $message);
    }

    public static function customWithoutHandler(): self
    {
        return new self('The Custom error strategy needs a handler.');
    }

    public static function handlerWithoutCustom(): self
    {
        return new self('The FailFast and Accumulate strategies take no handler; the Custom strategy takes one.');
    }
}
