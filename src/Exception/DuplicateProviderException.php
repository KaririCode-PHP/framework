<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DuplicateProviderException ────────────────────────────
// A provider listed twice (code 9302).
// ─────────────────────────────────────────────────────────────────────

/**
 * A provider class listed twice: each provider registers and boots once.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9302
 * (FrameworkCode::DuplicateProvider). Its private constructor fixes the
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
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Contract\DI\ServiceProvider;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 * use KaririCode\Framework\Exception\DuplicateProviderException;
 *
 * $cache = new class implements ServiceProvider {
 *     public function register(BindableContainer $container): void {}
 *
 *     public function boot(): void {}
 * };
 *
 * try {
 *     Application::create(__DIR__, Environment::Testing, new Container(), [$cache, $cache]);
 * } catch (DuplicateProviderException $refused) {
 *     assert($refused->provider === $cache::class);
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
final class DuplicateProviderException extends ConfigurationBase implements ConfigurationException
{
    /** The provider class. */
    public private(set) string $provider = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::DuplicateProvider, message: $message);
    }

    public static function listedTwice(string $provider): self
    {
        $failure = new self('The provider ' . self::quote($provider) . ' is listed twice; each provider registers and boots once.');
        $failure->provider = $provider;

        return $failure;
    }
}
