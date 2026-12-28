<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidPathException ──────────────────────────────────
// A path that leaves the application (code 9304).
// ─────────────────────────────────────────────────────────────────────

/**
 * A path inside the application that is not relative to the base path, or
 * holds a ".." segment.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9304
 * (FrameworkCode::InvalidPath). Its private constructor fixes the code;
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
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\InvalidPathException;
 *
 * $application = Application::create(__DIR__, Environment::Testing, new Container());
 *
 * try {
 *     $application->path('../etc/passwd');
 * } catch (InvalidPathException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidPath);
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
final class InvalidPathException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidPath, message: $message);
    }

    public static function outsideBase(): self
    {
        return new self('A path inside the application is relative to the base path and has no ".." segment.');
    }
}
