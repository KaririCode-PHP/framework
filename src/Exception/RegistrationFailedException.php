<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ContainerException;
use Throwable;

// ── Exception: RegistrationFailedException ───────────────────────────
// A provider that failed to register (code 9312).
// ─────────────────────────────────────────────────────────────────────

/**
 * A provider whose register() threw; no provider was booted. The failure
 * of the provider is the previous exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract ContainerFailure failure, code FW_9312
 * (FrameworkCode::RegistrationFailed). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * ProviderException, so a catch of that name takes it with the other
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
 *     $application->boot();   // a provider throws in register(): RegistrationFailedException FW_9312
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class RegistrationFailedException extends ContainerException implements ProviderException
{
    /** The provider class. */
    public private(set) string $provider = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: FrameworkCode::RegistrationFailed, message: $message, previous: $previous);
    }

    public static function inProvider(string $provider, Throwable $previous): self
    {
        $failure = new self('The provider ' . self::quote($provider) . ' failed while registering; no provider was booted.', $previous);
        $failure->provider = $provider;

        return $failure;
    }
}
