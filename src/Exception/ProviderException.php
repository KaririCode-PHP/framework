<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ContainerException;
use Throwable;

// ── Exception: ProviderException ─────────────────────────────────────
// A service provider failed while registering or booting.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when a provider's register() or boot() throws: the boot stops
 * there, and the provider's own exception is the previous one, so its
 * code and family stay readable. The message names the provider class
 * only; whatever the provider's exception says stays in that exception.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $application->boot();
 *     } catch (ProviderException $e) {
 *         $e->getPrevious(); // what the provider threw
 *     }
 *
 * References: ADR-001; ADR-012; kariricode/contract ADR-005
 * (ContainerFailure).
 *
 * @api
 */
final class ProviderException extends ContainerException implements FrameworkException
{
    public static function registrationFailed(string $provider, Throwable $previous): self
    {
        return new self(
            errorCode: FrameworkCode::RegistrationFailed,
            message: 'The provider ' . self::quote($provider) . ' failed while registering; no provider was booted.',
            previous: $previous,
        );
    }

    public static function bootFailed(string $provider, Throwable $previous): self
    {
        return new self(
            errorCode: FrameworkCode::BootFailed,
            message: 'The provider ' . self::quote($provider) . ' failed while booting; the application did not finish booting.',
            previous: $previous,
        );
    }
}
