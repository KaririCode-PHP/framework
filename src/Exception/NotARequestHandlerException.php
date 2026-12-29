<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotARequestHandlerException ───────────────────────────
// A request handler entry of another type (code 9320).
// ─────────────────────────────────────────────────────────────────────

/**
 * The container entry named as the request handler resolved to something
 * that is not a PSR-15 RequestHandlerInterface.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9320
 * (FrameworkCode::NotARequestHandler). Its private constructor fixes the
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
 * use KaririCode\Framework\Core\Http\HttpKernel;
 * use KaririCode\Framework\Exception\NotARequestHandlerException;
 *
 * $container = new Container();
 * $container->instance('router', new stdClass());
 *
 * try {
 *     HttpKernel::fromContainer($container, 'router');
 * } catch (NotARequestHandlerException $refused) {
 *     assert($refused->id === 'router' && $refused->type === 'stdClass');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-006; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NotARequestHandlerException extends ConfigurationBase implements ConfigurationException
{
    /** The container entry. */
    public private(set) string $id = '';

    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotARequestHandler, message: $message);
    }

    public static function resolvedTo(string $id, string $type): self
    {
        $failure = new self('The request handler ' . self::quote($id) . ' is ' . $type . ', not a PSR-15 RequestHandlerInterface.');
        $failure->id = $id;
        $failure->type = $type;

        return $failure;
    }
}
