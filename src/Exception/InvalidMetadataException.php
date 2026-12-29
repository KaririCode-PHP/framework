<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: InvalidMetadataException ──────────────────────────────
// A metadata entry of the wrong form (code 9330).
// ─────────────────────────────────────────────────────────────────────

/**
 * A metadata entry of a state without a non-empty string key, or with a
 * value that is not a scalar or null.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9330
 * (FrameworkCode::InvalidMetadata). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * FlowConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\InvalidMetadataException;
 *
 * try {
 *     PayloadState::create(990, metadata: ['' => 'req-7']);
 * } catch (InvalidMetadataException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidMetadata);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InvalidMetadataException extends ConfigurationBase implements FlowConfigurationException
{
    /** The key of the entry, or #position for a key that is not a string. */
    public private(set) string $entry = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InvalidMetadata, message: $message);
    }

    public static function entry(string $entry): self
    {
        $failure = new self('The metadata entry ' . self::quote($entry) . ' needs a non-empty string key and a scalar or null value.');
        $failure->entry = $entry;

        return $failure;
    }
}
