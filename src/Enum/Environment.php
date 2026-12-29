<?php

declare(strict_types=1);

namespace KaririCode\Framework\Enum;

use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\InvalidEnvironmentException;

// ── Enum: Environment ────────────────────────────────────────────────
// Where the application runs, read from APP_ENV and never guessed.
// ─────────────────────────────────────────────────────────────────────

/**
 * The four environments an application runs in. fromResolver() reads
 * the variable through kariricode/contract's EnvironmentResolver (the
 * dotenv and configurator packages implement it): an unset variable
 * means production, the environment without debug output; a value that
 * names none of the four, a typo such as `prod` included, is refused
 * instead of falling back to one with debug output on (ADR-008).
 *
 * ARFA 1.3 E-003: backed because the cases are the values operators
 * write into APP_ENV.
 *
 * Preconditions: the value is matched after trimming and lower-casing.
 *
 * Thread-safety: immutable.
 *
 * Side effects: fromResolver() reads one variable.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Environment\EnvironmentResolver;
 * use KaririCode\Framework\Enum\Environment;
 *
 * $resolver = new class implements EnvironmentResolver {
 *     public function get(string $name): ?string
 *     {
 *         return null;   // APP_ENV is not set
 *     }
 *
 *     public function has(string $name): bool
 *     {
 *         return false;
 *     }
 * };
 * $environment = Environment::fromResolver($resolver);
 *
 * assert($environment === Environment::Production && !$environment->isDebug());
 * ```
 *
 * References: ADR-008; kariricode/contract EnvironmentResolver; The
 * Twelve-Factor App, "III. Config"; OWASP ASVS 5.0 V13.4.2 (debug modes
 * disabled in production).
 *
 * @api
 */
enum Environment: string
{
    case Local = 'local';
    case Testing = 'testing';
    case Staging = 'staging';
    case Production = 'production';

    /** @throws ConfigurationException 9303 when the value names no environment */
    public static function fromResolver(EnvironmentResolver $resolver, string $variable = 'APP_ENV'): self
    {
        $value = $resolver->get($variable);

        if ($value === null) {
            return self::Production;
        }

        return self::tryFrom(strtolower(trim($value))) ?? throw InvalidEnvironmentException::fromVariable($variable);
    }

    /** Local and testing show errors in detail; staging and production never do. */
    public function isDebug(): bool
    {
        return match ($this) {
            self::Local, self::Testing => true,
            self::Staging, self::Production => false,
        };
    }
}
