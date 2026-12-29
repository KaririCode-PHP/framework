<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: ManifestUnwritableException ───────────────────────────
// A manifest cache that cannot be written (code 9307).
// ─────────────────────────────────────────────────────────────────────

/**
 * PackageManifest::cached() could not write its cache file. The operator
 * gives the process write access to the directory, or builds the cache at
 * deploy. The file is typed data, outside the message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9307
 * (FrameworkCode::ManifestUnwritable). Its private constructor fixes the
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
 * use KaririCode\Framework\Exception\ManifestUnwritableException;
 *
 * $base = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(6));
 * mkdir("{$base}/vendor/composer", recursive: true);
 * file_put_contents("{$base}/composer.json", '{"name":"shop/app"}');
 * file_put_contents("{$base}/vendor/composer/installed.json", '{"packages":[]}');
 *
 * try {
 *     PackageManifest::cached($base, "{$base}/missing/packages.json");
 * } catch (ManifestUnwritableException $refused) {
 *     assert(str_ends_with($refused->cacheFile, 'packages.json'));
 * }
 * assert(isset($refused));
 * array_map(unlink(...), ["{$base}/composer.json", "{$base}/vendor/composer/installed.json"]);
 * array_map(rmdir(...), ["{$base}/vendor/composer", "{$base}/vendor", $base]);
 * ```
 *
 * References: ADR-021; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class ManifestUnwritableException extends ConfigurationBase implements ConfigurationException
{
    /** The cache file, by its path. */
    public private(set) string $cacheFile = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::ManifestUnwritable, message: $message);
    }

    public static function atPath(string $cacheFile): self
    {
        $failure = new self('The package manifest cache cannot be written: give the process write access to its directory, or build the cache at deploy.');
        $failure->cacheFile = $cacheFile;

        return $failure;
    }
}
