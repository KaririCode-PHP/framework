<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidBasePathException ──────────────────────────────
// A base path that is not a readable directory (code 9300).
// ─────────────────────────────────────────────────────────────────────

/**
 * The base path of the application is not an absolute path to a readable
 * directory.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9300
 * (FrameworkCode::InvalidBasePath). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\InvalidBasePathException;
 *
 * try {
 *     Application::create('app', Environment::Testing, new Container());
 * } catch (InvalidBasePathException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidBasePath);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidBasePathException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidBasePath, message: $message);
    }

    public static function notAReadableDirectory(): self
    {
        return new self('The base path must be an absolute path to a readable directory.');
    }
}
