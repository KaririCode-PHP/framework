<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: AlreadyBootedException ────────────────────────────────
// A second boot on one container (code 9310).
// ─────────────────────────────────────────────────────────────────────

/**
 * The application booted on this container already, or a boot on it
 * failed: boot again on a new container.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9310
 * (FrameworkCode::AlreadyBooted). Its private constructor fixes the code;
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
 * use KaririCode\Framework\Exception\AlreadyBootedException;
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * $application = Application::create(__DIR__, Environment::Testing, new Container());
 * $application->boot();
 *
 * try {
 *     $application->boot();
 * } catch (AlreadyBootedException $refused) {
 *     assert($refused->errorCode === FrameworkCode::AlreadyBooted);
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
final class AlreadyBootedException extends ConfigurationBase implements ConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::AlreadyBooted, message: $message);
    }

    public static function onThisContainer(): self
    {
        return new self('The application has already booted on this container, or a boot on it failed; boot again on a new container.');
    }
}
