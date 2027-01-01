<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Discovery;

use Closure;
use JsonException;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\DuplicateProviderException;
use KaririCode\Framework\Exception\ManifestUnreadableException;
use KaririCode\Framework\Exception\ManifestUnwritableException;
use KaririCode\Framework\Exception\UndiscoverableProviderException;
use ReflectionClass;
use ReflectionException;

// ── Discovery: PackageManifest ───────────────────────────────────────
// The providers the installed packages declare in their composer.json.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the providers each installed package declares under
 * `extra.kariricode.providers` of its composer.json, from the
 * installed.json Composer writes, so an application boots what it
 * installs without listing every provider. A package's providers come
 * after the providers of the packages it requires, and the application's
 * own, declared the same way in its composer.json, come last. The
 * application keeps a package out with `extra.kariricode.dont-discover`
 * (package names, or "*" for every package). Nothing is guessed: the
 * names come from the packages' own metadata, and a declared class that
 * does not exist, is no ServiceProvider or needs constructor arguments
 * stops the boot with 9306 instead of being skipped (ADR-003). A provider
 * that needs its configuration is built by the application and passed to
 * providers(), where it takes the place of the declared class.
 *
 * Preconditions: the base path holds the application's composer.json and
 * its vendor directory (config.vendor-dir, "vendor" by default); the
 * cache file of cached() is the application's own, in a directory the
 * process can write.
 *
 * Thread-safety: immutable; cached() writes its file through a temporary
 * file and an atomic rename, so concurrent workers never read half a
 * file.
 *
 * Side effects: reads two Composer files; cached() writes its cache file
 * when the installed packages changed or the file is missing or damaged;
 * providers() builds the providers.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Contract\DI\ServiceProvider;
 * use KaririCode\Framework\Core\Discovery\PackageManifest;
 *
 * final class CacheProvider implements ServiceProvider
 * {
 *     public function register(BindableContainer $container): void {}
 *
 *     public function boot(): void {}
 * }
 *
 * $base = sys_get_temp_dir() . '/shop-' . bin2hex(random_bytes(6));
 * mkdir("{$base}/vendor/composer", recursive: true);
 * file_put_contents("{$base}/composer.json", json_encode(['name' => 'shop/app']));
 * file_put_contents("{$base}/vendor/composer/installed.json", json_encode(['packages' => [[
 *     'name' => 'shop/cache',
 *     'extra' => ['kariricode' => ['providers' => [CacheProvider::class]]],
 * ]]]));
 *
 * $providers = PackageManifest::fromComposer($base)->providers();
 *
 * array_map(unlink(...), ["{$base}/composer.json", "{$base}/vendor/composer/installed.json"]);
 * array_map(rmdir(...), ["{$base}/vendor/composer", "{$base}/vendor", $base]);
 * assert($providers[0] instanceof CacheProvider);
 * ```
 *
 * References: ADR-004; ADR-021; Composer, "composer.json schema" (extra)
 * and the vendor/composer/installed.json it writes; KaririCode
 * Specification 4.8.1 §31.
 *
 * @see https://getcomposer.org/doc/04-schema.md#extra
 *
 * @api
 */
final readonly class PackageManifest
{
    /** The key under `extra` of composer.json. */
    private const string KEY = 'kariricode';

    /** A PHP class name, with its namespace. */
    private const string CLASS_NAME = '/\A[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*+(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*+)*+\z/';

    /** The layout of the cache file; a cache of another layout is rebuilt. */
    private const int CACHE_LAYOUT = 1;

    /**
     * @param array<string, list<string>> $packages package name => the provider classes it declares, in boot order
     * @param string                            $stamp    a hash of each Composer file it was read from
     */
    private function __construct(
        public array $packages,
        public string $stamp,
    ) {}

    /**
     * Reads the manifest from the application's Composer files.
     *
     * @throws ConfigurationException 9305 for a Composer file that is missing or unreadable, 9306 for an entry that is no class name
     */
    public static function fromComposer(string $basePath): self
    {
        $files = self::files($basePath);

        return self::read(files: $files, stamp: self::stamp($files));
    }

    /**
     * The manifest from its cache file while the installed packages stay
     * the same; read again and written to the file when they changed, or
     * when the file is missing or damaged.
     *
     * @throws ConfigurationException 9305 for a Composer file that is missing or unreadable, 9306 for an entry that is no class name,
     *                                9307 when the cache file cannot be written
     */
    public static function cached(string $basePath, string $cacheFile): self
    {
        $files = self::files($basePath);
        $stamp = self::stamp($files);
        $cached = self::fromCache(file: $cacheFile, stamp: $stamp);

        if ($cached !== null) {
            return $cached;
        }

        $manifest = self::read(files: $files, stamp: $stamp);
        $manifest->write($cacheFile);

        return $manifest;
    }

    /** @return list<string> every declared provider class, in boot order */
    public function providerClasses(): array
    {
        return array_merge(...array_values($this->packages));
    }

    /**
     * The providers to boot, in boot order: each declared provider built
     * with no argument, unless the application passes an instance of the
     * same class, which takes its place; the application's other providers
     * follow in the order given.
     *
     * @return list<ServiceProvider>
     *
     * @throws ConfigurationException 9302 for two providers of one class, 9306 for a declared class that does not exist, is no
     *                                ServiceProvider or needs arguments
     */
    public function providers(ServiceProvider ...$configured): array
    {
        $given = [];

        foreach ($configured as $provider) {
            $given[$provider::class] = isset($given[$provider::class]) ? throw DuplicateProviderException::listedTwice($provider::class) : $provider;
        }

        $providers = [];

        foreach ($this->packages as $package => $classes) {
            foreach ($classes as $class) {
                $providers[] = $given[$class] ?? self::build(package: $package, provider: $class);
                unset($given[$class]);
            }
        }

        return [...$providers, ...array_values($given)];
    }

    // ── Composer files ───────────────────────────────────────────────────

    /**
     * @return array{root: string, installed: string}
     *
     * @throws ConfigurationException 9305
     */
    private static function files(string $basePath): array
    {
        $root = $basePath . DIRECTORY_SEPARATOR . 'composer.json';

        if (!is_file($root)) {
            throw ManifestUnreadableException::rootMissing($root);
        }

        $installed = self::vendorDirectory(basePath: dirname($root), root: self::json($root)) . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.json';

        if (!is_file($installed)) {
            throw ManifestUnreadableException::installedMissing($installed);
        }

        return ['root' => $root, 'installed' => $installed];
    }

    /** @param array<array-key, mixed> $root */
    private static function vendorDirectory(string $basePath, array $root): string
    {
        $directory = self::stringAt(self::arrayAt($root, 'config'), 'vendor-dir') ?? 'vendor';

        return preg_match('#\A(?:/|[A-Za-z]:[/\\\\])#', $directory) === 1 ? $directory : $basePath . DIRECTORY_SEPARATOR . $directory;
    }

    /**
     * The content and not the time: a deployment may set the same time on
     * every file, and keep the cache file of the version before it.
     *
     * @param array{root: string, installed: string} $files
     */
    private static function stamp(array $files): string
    {
        return self::quietly(static fn(): string => (string) hash_file('xxh128', $files['root']) . ':' . (string) hash_file('xxh128', $files['installed']));
    }

    /**
     * @param array{root: string, installed: string} $files
     *
     * @throws ConfigurationException 9305, 9306
     */
    private static function read(array $files, string $stamp): self
    {
        $root = self::json($files['root']);
        $excluded = self::excluded(root: $root, file: $files['root']);
        $declared = [];

        foreach (self::inDependencyOrder(self::installedPackages($files['installed'])) as $name => $package) {
            if (!isset($excluded['*']) && !isset($excluded[$name])) {
                $declared[$name] = self::declared(package: $name, metadata: $package);
            }
        }

        $name = self::stringAt($root, 'name') ?? '__root__';
        $declared[$name] = self::declared(package: $name, metadata: $root);

        return new self(packages: array_filter($declared, static fn(array $classes): bool => $classes !== []), stamp: $stamp);
    }

    /**
     * The packages of installed.json: a list (Composer 1) or the list under "packages" (Composer 2).
     *
     * @return array<string, array<array-key, mixed>> package name => its metadata, in the order of the file
     *
     * @throws ConfigurationException 9305
     */
    private static function installedPackages(string $file): array
    {
        $installed = self::json($file);
        $packages = (array_is_list($installed) ? $installed : (isset($installed['packages']) ? self::listAt($installed, 'packages') : null)) ?? throw ManifestUnreadableException::malformed($file);
        $byName = [];

        foreach (array_map(static fn(mixed $package): array => is_array($package) ? $package : throw ManifestUnreadableException::malformed($file), $packages) as $package) {
            $byName[self::stringAt($package, 'name') ?? throw ManifestUnreadableException::malformed($file)] = $package;
        }

        return $byName;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws ConfigurationException 9305
     */
    private static function json(string $file): array
    {
        $contents = self::quietly(static fn(): string|false => file_get_contents($file));

        if (!is_string($contents)) {
            throw ManifestUnreadableException::unreadable($file);
        }

        try {
            return self::anArray(json_decode(json: $contents, associative: true, flags: JSON_THROW_ON_ERROR)) ?? throw ManifestUnreadableException::malformed($file);
        } catch (JsonException) {
            throw ManifestUnreadableException::notJson($file);
        }
    }

    /**
     * @param array<array-key, mixed> $root
     *
     * @return array<string, true>
     *
     * @throws ConfigurationException 9305
     */
    private static function excluded(array $root, string $file): array
    {
        $names = self::listAt(self::arrayAt(self::arrayAt($root, 'extra'), self::KEY), 'dont-discover') ?? throw ManifestUnreadableException::malformed($file);

        return array_fill_keys(
            array_map(static fn(mixed $name): string => is_string($name) ? $name : throw ManifestUnreadableException::malformed($file), $names),
            true,
        );
    }

    /**
     * Each package after the packages it requires, the rest in the order of installed.json.
     *
     * @param array<string, array<array-key, mixed>> $byName
     *
     * @return array<string, array<array-key, mixed>>
     */
    private static function inDependencyOrder(array $byName): array
    {
        $ordered = [];
        $visiting = [];

        foreach (array_keys($byName) as $name) {
            self::visit(name: $name, byName: $byName, ordered: $ordered, visiting: $visiting);
        }

        return $ordered;
    }

    /**
     * @param array<string, array<array-key, mixed>> $byName
     * @param array<string, array<array-key, mixed>> $ordered
     * @param array<string, string>                  $visiting
     */
    private static function visit(string $name, array $byName, array &$ordered, array &$visiting): void
    {
        if (isset($ordered[$name]) || isset($visiting[$name])) {
            return; // placed already, or a require cycle, which Composer allows
        }

        $visiting[$name] = $name;

        foreach (array_keys(self::arrayAt($byName[$name], 'require')) as $required) {
            if (is_string($required) && isset($byName[$required])) {
                self::visit(name: $required, byName: $byName, ordered: $ordered, visiting: $visiting);
            }
        }

        $ordered[$name] = $byName[$name];
    }

    /**
     * @param array<array-key, mixed> $metadata
     *
     * @return list<string>
     *
     * @throws ConfigurationException 9306
     */
    private static function declared(string $package, array $metadata): array
    {
        $providers = self::listAt(self::arrayAt(self::arrayAt($metadata, 'extra'), self::KEY), 'providers') ?? throw UndiscoverableProviderException::notAClassName($package);

        return array_map(
            static fn(mixed $provider): string => is_string($provider) && preg_match(self::CLASS_NAME, ltrim($provider, '\\')) === 1
                ? ltrim($provider, '\\')
                : throw UndiscoverableProviderException::notAClassName($package),
            $providers,
        );
    }

    /** @param array<array-key, mixed> $data */
    private static function stringAt(array $data, string $key): ?string
    {
        return isset($data[$key]) && is_string($data[$key]) ? $data[$key] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed> the array under the key; an empty one when the key holds none
     */
    private static function arrayAt(array $data, string $key): array
    {
        return isset($data[$key]) && is_array($data[$key]) ? $data[$key] : [];
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<mixed>|null the list under the key; an empty one when the key is absent; null when it holds anything else
     */
    private static function listAt(array $data, string $key): ?array
    {
        if (!isset($data[$key])) {
            return [];
        }

        return is_array($data[$key]) && array_is_list($data[$key]) ? $data[$key] : null;
    }

    /** @return array<array-key, mixed>|null */
    private static function anArray(mixed $value): ?array
    {
        return is_array($value) ? $value : null;
    }

    // ── Providers ────────────────────────────────────────────────────────

    /** @throws ConfigurationException 9306 */
    private static function build(string $package, string $provider): ServiceProvider
    {
        try {
            /**
             * PHPStan and Psalm type the argument as class-string; a name from Composer metadata becomes one only here, where the
             * ReflectionException of a missing class is the check (E-077).
             *
             * @psalm-suppress ArgumentTypeCoercion
             * @phpstan-ignore argument.type
             */
            $class = new ReflectionClass($provider);
        } catch (ReflectionException) {
            throw UndiscoverableProviderException::classMissing($package, $provider);
        }

        if (!$class->isInstantiable() || !$class->implementsInterface(ServiceProvider::class)) {
            throw UndiscoverableProviderException::notAProvider($package, $provider);
        }

        $constructor = $class->getConstructor();

        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            throw UndiscoverableProviderException::unconfigured($package, $provider);
        }

        /** @var ServiceProvider $instance PHPStan and Psalm do not narrow newInstance() by the implementsInterface() check above (E-077). */
        $instance = $class->newInstance();

        return $instance;
    }

    // ── Cache ────────────────────────────────────────────────────────────

    /** The cached manifest when its file holds the stamp given; null for a missing, stale or damaged file, which is rebuilt. */
    private static function fromCache(string $file, string $stamp): ?self
    {
        $cached = self::cacheOf($file);

        if ($cached === null || ($cached['layout'] ?? null) !== self::CACHE_LAYOUT || ($cached['stamp'] ?? null) !== $stamp || !is_array($cached['packages'] ?? null)) {
            return null;
        }

        $packages = self::cachedPackages(self::arrayAt($cached, 'packages'));

        return $packages === null ? null : new self(packages: $packages, stamp: $stamp);
    }

    /** @return array<array-key, mixed>|null the decoded cache file; null when it is missing or not a JSON object */
    private static function cacheOf(string $file): ?array
    {
        $contents = self::quietly(static fn(): string|false => file_get_contents($file));

        try {
            return is_string($contents) ? self::anArray(json_decode(json: $contents, associative: true, flags: JSON_THROW_ON_ERROR)) : null;
        } catch (JsonException) {
            return null;
        }
    }

    /**
     * @param array<array-key, mixed> $cached
     *
     * @return array<string, list<string>>|null null when a package is no name or its classes are no list of class names
     */
    private static function cachedPackages(array $cached): ?array
    {
        $packages = [];

        foreach (array_keys($cached) as $package) {
            $names = self::classNames($cached[$package]);

            if (!is_string($package) || $names === null) {
                return null;
            }

            $packages[$package] = $names;
        }

        return $packages;
    }

    /** @return list<string>|null the class names of a cached list; null when any entry is not one */
    private static function classNames(mixed $classes): ?array
    {
        if (!is_array($classes) || !array_is_list($classes) || $classes === []) {
            return null;
        }

        $names = array_map(static fn(mixed $class): string => is_string($class) && preg_match(self::CLASS_NAME, $class) === 1 ? $class : '', $classes);

        return array_filter($names, static fn(string $name): bool => $name === '') === [] ? $names : null;
    }

    /** @throws ConfigurationException 9307 */
    private function write(string $file): void
    {
        $json = json_encode(['layout' => self::CACHE_LAYOUT, 'stamp' => $this->stamp, 'packages' => $this->packages], JSON_THROW_ON_ERROR);
        $temporary = sprintf('%s.%s.tmp', $file, bin2hex(random_bytes(8)));
        $written = self::quietly(static fn(): int|false => file_put_contents(filename: $temporary, data: $json, flags: LOCK_EX)) !== false
            && self::quietly(static fn(): bool => rename($temporary, $file));

        if (!$written) {
            self::quietly(static fn(): bool => unlink($temporary));

            throw ManifestUnwritableException::atPath($file);
        }
    }

    /**
     * Runs a filesystem call without its PHP warning: the caller checks the result and throws its own failure.
     *
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    private static function quietly(Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
