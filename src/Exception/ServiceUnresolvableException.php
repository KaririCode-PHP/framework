<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use Throwable;

// ── Exception: ServiceUnresolvableException ──────────────────────────
// A kernel service the container cannot resolve (code 9322).
// ─────────────────────────────────────────────────────────────────────

/**
 * The container could not resolve the request handler or a middleware the
 * kernel names. The failure of the container is the previous exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9322
 * (FrameworkCode::ServiceUnresolvable). Its private constructor fixes the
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
 * use KaririCode\Framework\Exception\ServiceUnresolvableException;
 *
 * try {
 *     HttpKernel::fromContainer(new Container(), 'router');
 * } catch (ServiceUnresolvableException $refused) {
 *     assert($refused->id === 'router');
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
final class ServiceUnresolvableException extends ConfigurationBase implements ConfigurationException
{
    /** The container entry. */
    public private(set) string $id = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: FrameworkCode::ServiceUnresolvable, message: $message, previous: $previous);
    }

    public static function requestHandler(string $id, Throwable $previous): self
    {
        $failure = new self('The request handler ' . self::quote($id) . ' could not be resolved from the container.', $previous);
        $failure->id = $id;

        return $failure;
    }

    public static function middleware(string $id, Throwable $previous): self
    {
        $failure = new self('The middleware ' . self::quote($id) . ' could not be resolved from the container.', $previous);
        $failure->id = $id;

        return $failure;
    }
}
