<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use Throwable;

// ── Exception: ConfigurationException ────────────────────────────────
// The application is set up wrong: found while it is built or booted.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised for a setup the kernel refuses rather than guesses at: a base
 * path that is not a readable directory, a provider that is not one or
 * is listed twice, an environment name it does not know, a path that
 * leaves the base path, a second boot, a service resolved while
 * providers still register, and a kernel service that is missing or of
 * the wrong kind; and, in the ARFA core, state metadata that is not a
 * map of scalars, a bounded retention below one transition, a stage
 * name outside the metric-safe alphabet or listed twice, an error
 * handler given to the wrong strategy, a skipped stage the pipeline
 * does not have, and threshold rules that are malformed or too many.
 * Messages name variables, classes, service ids and stage names;
 * rejected values, paths included, stay out of them (Spec V4.3.3 E-047).
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Environment::fromResolver($resolver); // APP_ENV=prod: [FW_9303]
 *
 * References: ADR-008; ADR-012; ADR-015; Spec V4.3.3 §8.4, E-047.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements FrameworkException
{
    public static function invalidBasePath(): self
    {
        return new self(FrameworkCode::InvalidBasePath, 'The base path must be an absolute path to a readable directory.');
    }

    public static function notAProvider(int $position, string $type): self
    {
        return new self(
            FrameworkCode::NotAProvider,
            "Provider #{$position} is {$type}, not a KaririCode\\Contract\\DI\\ServiceProvider.",
        );
    }

    public static function duplicateProvider(string $provider): self
    {
        return new self(
            FrameworkCode::DuplicateProvider,
            'The provider ' . self::quote($provider) . ' is listed twice; each provider registers and boots once.',
        );
    }

    public static function invalidEnvironment(string $variable): self
    {
        return new self(
            FrameworkCode::InvalidEnvironment,
            'The environment variable ' . self::quote($variable) . ' must be local, testing, staging or production.',
        );
    }

    public static function invalidPath(): self
    {
        return new self(FrameworkCode::InvalidPath, 'A path inside the application is relative to the base path and has no ".." segment.');
    }

    public static function alreadyBooted(): self
    {
        return new self(
            FrameworkCode::AlreadyBooted,
            'The application has already booted on this container, or a boot on it failed; boot again on a new container.',
        );
    }

    public static function resolvedWhileRegistering(string $id): self
    {
        return new self(
            FrameworkCode::ResolvedWhileRegistering,
            self::quote($id) . ' was resolved while providers were registering; resolve services in boot() or later.',
        );
    }

    public static function notARequestHandler(string $id, string $type): self
    {
        return new self(
            FrameworkCode::NotARequestHandler,
            'The request handler ' . self::quote($id) . " is {$type}, not a PSR-15 RequestHandlerInterface.",
        );
    }

    public static function notAMiddleware(string $id, string $type): self
    {
        return new self(
            FrameworkCode::NotAMiddleware,
            'The middleware ' . self::quote($id) . " is {$type}, not a PSR-15 MiddlewareInterface.",
        );
    }

    public static function serviceUnresolvable(string $role, string $id, Throwable $previous): self
    {
        return new self(
            errorCode: FrameworkCode::ServiceUnresolvable,
            message: "The {$role} " . self::quote($id) . ' could not be resolved from the container.',
            previous: $previous,
        );
    }

    /** @param string $entry the key, or "#" and the position for a key that is no string */
    public static function invalidMetadata(string $entry): self
    {
        return new self(
            FrameworkCode::InvalidMetadata,
            'The metadata entry ' . self::quote($entry) . ' needs a non-empty string key and a scalar or null value.',
        );
    }

    public static function invalidRetention(): self
    {
        return new self(FrameworkCode::InvalidRetention, 'A bounded retention policy keeps at least one transition.');
    }

    public static function invalidStageName(): self
    {
        return new self(
            FrameworkCode::InvalidStageName,
            'A stage name is 1 to 64 lowercase letters, digits, ".", "_" or "-", and starts with a letter or a digit.',
        );
    }

    public static function duplicateStage(string $stage): self
    {
        return new self(
            FrameworkCode::DuplicateStage,
            'The stage ' . self::quote($stage) . ' is listed twice; each stage runs once per pipeline run.',
        );
    }

    public static function errorHandlerMismatch(): self
    {
        return new self(
            FrameworkCode::ErrorHandlerMismatch,
            'The Custom error strategy needs a handler, and the FailFast and Accumulate strategies take none.',
        );
    }

    public static function unknownStage(string $stage): self
    {
        return new self(FrameworkCode::UnknownStage, 'The pipeline has no stage ' . self::quote($stage) . ' to skip.');
    }

    public static function invalidRule(): self
    {
        return new self(
            FrameworkCode::InvalidRule,
            'A threshold rule names a metric of ARFA 1.3 §9.2 that a pipeline run reports, and a finite threshold.',
        );
    }

    public static function tooManyRules(int $limit): self
    {
        return new self(
            FrameworkCode::TooManyRules,
            "Adaptive control evaluates at most {$limit} rules after each run, so its cost per run stays bounded.",
        );
    }
}
