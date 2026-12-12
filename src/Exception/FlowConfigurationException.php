<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: FlowConfigurationException ────────────────────────────
// The ARFA core is set up wrong: found when a state, a pipeline or
// an adaptive control is built.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised for an ARFA core setup the package refuses rather than guesses
 * at, while a state, a pipeline or an adaptive control is built: state
 * metadata that is not a map of scalars, a bounded retention below one
 * transition, a stage name outside the metric-safe alphabet or listed
 * twice, an error handler given to the wrong strategy, a skipped stage
 * the pipeline does not have, and threshold rules that are malformed or
 * too many. It belongs to the configuration family, like the kernel's
 * ConfigurationException, and keeps the ARFA codes 9330 to 9369 apart
 * from the kernel's. Messages name variables, stage names and limits;
 * rejected values stay out of them (Spec V4.3.3 E-047).
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     RetentionPolicy::bounded(0); // [FW_9331] A bounded retention policy keeps at least one transition.
 *
 * References: ADR-012; ADR-015; Spec V4.3.3 §8.4, E-047.
 *
 * @experimental
 */
final class FlowConfigurationException extends ConfigurationBase implements FrameworkException
{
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
