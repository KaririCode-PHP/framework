<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ManifestUnreadableException ───────────────────────────
// Composer metadata the package manifest cannot read (code 9305).
// ─────────────────────────────────────────────────────────────────────

/**
 * The package manifest reads the application's composer.json and
 * Composer's installed.json; one of them is missing, cannot be read, is
 * not JSON or does not have the layout Composer writes. The file is typed
 * data, outside the message: messages carry no path.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9305
 * (FrameworkCode::ManifestUnreadable). Its private constructor fixes the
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
 * use KaririCode\Framework\Core\Discovery\PackageManifest;
 * use KaririCode\Framework\Exception\ManifestUnreadableException;
 *
 * try {
 *     PackageManifest::fromComposer(sys_get_temp_dir() . '/no-such-shop');
 * } catch (ManifestUnreadableException $refused) {
 *     assert(str_ends_with($refused->composerFile, 'composer.json'));
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-021; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class ManifestUnreadableException extends ConfigurationBase implements ConfigurationException
{
    /** The Composer file, by its path. */
    public private(set) string $composerFile = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::ManifestUnreadable, message: $message);
    }

    public static function installedMissing(string $composerFile): self
    {
        $failure = new self('Composer\'s installed.json is missing: install the dependencies with Composer first.');
        $failure->composerFile = $composerFile;

        return $failure;
    }

    public static function rootMissing(string $composerFile): self
    {
        $failure = new self('The application has no composer.json at its base path.');
        $failure->composerFile = $composerFile;

        return $failure;
    }

    public static function unreadable(string $composerFile): self
    {
        $failure = new self('A Composer file the package manifest reads cannot be read: give the process read access to it.');
        $failure->composerFile = $composerFile;

        return $failure;
    }

    public static function notJson(string $composerFile): self
    {
        $failure = new self('A Composer file the package manifest reads is not valid JSON.');
        $failure->composerFile = $composerFile;

        return $failure;
    }

    public static function malformed(string $composerFile): self
    {
        $failure = new self('A Composer file the package manifest reads does not have the layout Composer writes.');
        $failure->composerFile = $composerFile;

        return $failure;
    }
}
