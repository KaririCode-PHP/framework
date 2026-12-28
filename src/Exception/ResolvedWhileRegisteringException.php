<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ResolvedWhileRegisteringException ─────────────────────
// A service resolved while providers register (code 9311).
// ─────────────────────────────────────────────────────────────────────

/**
 * A provider resolved a service from the container in register(): services
 * are resolved in boot() or later.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9311
 * (FrameworkCode::ResolvedWhileRegistering). Its private constructor fixes
 * the code; each named constructor states one rule. It implements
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
 * use KaririCode\Framework\Exception\RegistrationFailedException;
 * use KaririCode\Framework\Exception\ResolvedWhileRegisteringException;
 *
 * $broken = new class implements ServiceProvider {
 *     public function register(BindableContainer $container): void
 *     {
 *         $container->get('logger');   // resolve in boot(), not here
 *     }
 *
 *     public function boot(): void {}
 * };
 * $application = Application::create(__DIR__, Environment::Testing, new Container(), [$broken]);
 *
 * try {
 *     $application->boot();
 * } catch (RegistrationFailedException $refused) {
 *     assert($refused->getPrevious() instanceof ResolvedWhileRegisteringException
 *         && $refused->getPrevious()->id === 'logger');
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
final class ResolvedWhileRegisteringException extends ConfigurationBase implements ConfigurationException
{
    /** The container entry. */
    public private(set) string $id = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::ResolvedWhileRegistering, message: $message);
    }

    public static function service(string $id): self
    {
        $failure = new self(self::quote($id) . ' was resolved while providers were registering; resolve services in boot() or later.');
        $failure->id = $id;

        return $failure;
    }
}
