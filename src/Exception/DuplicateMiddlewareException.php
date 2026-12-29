<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DuplicateMiddlewareException ──────────────────────────
// A middleware listed twice in a stack (code 9323).
// ─────────────────────────────────────────────────────────────────────

/**
 * A middleware stack lists the same container entry twice, in one slot or
 * in two, so each request would run it twice.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9323
 * (FrameworkCode::DuplicateMiddleware). Its private constructor fixes the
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
 * use KaririCode\Framework\Core\Http\MiddlewareSlot;
 * use KaririCode\Framework\Core\Http\MiddlewareStack;
 * use KaririCode\Framework\Exception\DuplicateMiddlewareException;
 *
 * try {
 *     MiddlewareStack::empty()->with(MiddlewareSlot::Cors, 'cors', 'cors');
 * } catch (DuplicateMiddlewareException $refused) {
 *     assert($refused->id === 'cors');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-021; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class DuplicateMiddlewareException extends ConfigurationBase implements ConfigurationException
{
    /** The container entry. */
    public private(set) string $id = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::DuplicateMiddleware, message: $message);
    }

    public static function inStack(string $id): self
    {
        $failure = new self('The middleware ' . self::quote($id) . ' is listed twice in the stack.');
        $failure->id = $id;

        return $failure;
    }
}
