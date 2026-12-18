<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAMiddlewareException ───────────────────────────────
// A middleware entry of another type (code 9321).
// ─────────────────────────────────────────────────────────────────────

/**
 * A container entry or an object named as middleware that is not a PSR-15
 * MiddlewareInterface.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9321
 * (FrameworkCode::NotAMiddleware). Its private constructor fixes the code;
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
 *     HttpKernel::fromContainer($container, 'router', ['cors']);   // NotAMiddlewareException FW_9321
 *
 * References: ADR-006; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NotAMiddlewareException extends ConfigurationBase implements ConfigurationException
{
    /** The container entry. */
    public private(set) string $id = '';

    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAMiddleware, message: $message);
    }

    public static function resolvedTo(string $id, string $type): self
    {
        $failure = new self('The middleware ' . self::quote($id) . ' is ' . $type . ', not a PSR-15 MiddlewareInterface.');
        $failure->id = $id;
        $failure->type = $type;

        return $failure;
    }
}
