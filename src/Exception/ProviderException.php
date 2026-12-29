<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

// ── Exception: ProviderException ─────────────────────────────────────
// A provider that failed to register or boot (codes 9312, 9313).
// ─────────────────────────────────────────────────────────────────────

/**
 * A provider that threw while registering or booting; its failure is the
 * previous exception.
 *
 * Implemented by the final failures BootFailedException (FW_9313),
 * RegistrationFailedException (FW_9312). Since 6.0.0 it is an interface:
 * each failure is its own final class (ADR-019), and a catch of this name
 * keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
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
 * use KaririCode\Framework\Exception\ProviderException;
 *
 * $broken = new class implements ServiceProvider {
 *     public function register(BindableContainer $container): void
 *     {
 *         throw new RuntimeException('No cache directory.');
 *     }
 *
 *     public function boot(): void {}
 * };
 * $application = Application::create(__DIR__, Environment::Testing, new Container(), [$broken]);
 *
 * try {
 *     $application->boot();
 * } catch (ProviderException $refused) {
 *     assert($refused->getPrevious()?->getMessage() === 'No cache directory.');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface ProviderException extends FrameworkException {}
