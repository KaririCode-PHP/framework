<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: UndiscoverableProviderException ───────────────────────
// A declared provider the manifest cannot build (code 9306).
// ─────────────────────────────────────────────────────────────────────

/**
 * A package declares, in extra.kariricode.providers of its composer.json,
 * a provider the manifest cannot build: a class that does not exist, one
 * that is no kariricode/contract ServiceProvider, one whose constructor
 * needs arguments the application did not give, or an entry that is no
 * class name. The package and the class come from Composer metadata,
 * quoted.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9306
 * (FrameworkCode::UndiscoverableProvider). Its private constructor fixes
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
 * use KaririCode\Framework\Core\Discovery\PackageManifest;
 * use KaririCode\Framework\Exception\UndiscoverableProviderException;
 *
 * $base = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(6));
 * mkdir("{$base}/vendor/composer", recursive: true);
 * file_put_contents("{$base}/composer.json", json_encode([
 *     'name' => 'shop/app',
 *     'extra' => ['kariricode' => ['providers' => ['Shop\\MissingProvider']]],
 * ]));
 * file_put_contents("{$base}/vendor/composer/installed.json", '{"packages":[]}');
 * $manifest = PackageManifest::fromComposer($base);
 * array_map(unlink(...), ["{$base}/composer.json", "{$base}/vendor/composer/installed.json"]);
 * array_map(rmdir(...), ["{$base}/vendor/composer", "{$base}/vendor", $base]);
 *
 * try {
 *     $manifest->providers();
 * } catch (UndiscoverableProviderException $refused) {
 *     assert($refused->package === 'shop/app' && $refused->provider === 'Shop\\MissingProvider');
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
final class UndiscoverableProviderException extends ConfigurationBase implements ConfigurationException
{
    /** The Composer package that declares the provider. */
    public private(set) string $package = '';

    /** The provider class, as the package declares it. */
    public private(set) string $provider = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::UndiscoverableProvider, message: $message);
    }

    public static function classMissing(string $package, string $provider): self
    {
        $failure = new self('The package ' . self::quote($package) . ' declares the provider ' . self::quote($provider) . ', which does not exist.');
        $failure->package = $package;
        $failure->provider = $provider;

        return $failure;
    }

    public static function notAProvider(string $package, string $provider): self
    {
        $failure = new self('The package ' . self::quote($package) . ' declares ' . self::quote($provider) . ', which is not a kariricode/contract ServiceProvider.');
        $failure->package = $package;
        $failure->provider = $provider;

        return $failure;
    }

    public static function unconfigured(string $package, string $provider): self
    {
        $failure = new self('The package ' . self::quote($package) . ' declares the provider ' . self::quote($provider) . ', whose constructor needs arguments: build it in the application with its configuration, or keep the package out of discovery.');
        $failure->package = $package;
        $failure->provider = $provider;

        return $failure;
    }

    public static function notAClassName(string $package): self
    {
        $failure = new self('The package ' . self::quote($package) . ' declares a provider that is not a class name.');
        $failure->package = $package;

        return $failure;
    }
}
