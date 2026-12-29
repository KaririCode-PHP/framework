<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAProviderException ─────────────────────────────────
// A provider entry that is not a ServiceProvider (code 9301).
// ─────────────────────────────────────────────────────────────────────

/**
 * An entry of the list of providers that does not implement
 * kariricode/contract's ServiceProvider.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9301
 * (FrameworkCode::NotAProvider). Its private constructor fixes the code;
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
 * use KaririCode\Framework\Exception\NotAProviderException;
 *
 * try {
 *     Application::create(__DIR__, Environment::Testing, new Container(), [new stdClass()]);
 * } catch (NotAProviderException $refused) {
 *     assert($refused->position === 1 && $refused->type === 'stdClass');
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
final class NotAProviderException extends ConfigurationBase implements ConfigurationException
{
    /** The position of the entry in the list, from 1. */
    public private(set) int $position = 0;

    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAProvider, message: $message);
    }

    public static function atPosition(int $position, string $type): self
    {
        $failure = new self('Provider #' . $position . ' is ' . $type . ', not a KaririCode\\Contract\\DI\\ServiceProvider.');
        $failure->position = $position;
        $failure->type = $type;

        return $failure;
    }
}
