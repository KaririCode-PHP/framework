<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Discovery;

use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\DuplicateProviderException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\ManifestUnreadableException;
use KaririCode\Framework\Exception\ManifestUnwritableException;
use KaririCode\Framework\Exception\UndiscoverableProviderException;
use KaririCode\Framework\Tests\Support\AbstractDeclaredProvider;
use KaririCode\Framework\Tests\Support\ConfiguredProvider;
use KaririCode\Framework\Tests\Support\DiscoveredCacheProvider;
use KaririCode\Framework\Tests\Support\DiscoveredRouterProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageManifest::class)]
#[CoversClass(ManifestUnreadableException::class)]
#[CoversClass(ManifestUnwritableException::class)]
#[CoversClass(UndiscoverableProviderException::class)]
#[CoversClass(DuplicateProviderException::class)]
final class PackageManifestTest extends TestCase
{
    private const string CACHE = DiscoveredCacheProvider::class;
    private const string ROUTER = DiscoveredRouterProvider::class;

    /** @var list<string> the directories this test made, removed after it */
    private array $made = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->made as $directory) {
            self::remove($directory);
        }
    }

    #[Test]
    public function aPackageComesAfterThePackagesItRequiresAndTheApplicationLast(): void
    {
        $base = $this->application(
            root: ['name' => 'acme/shop', 'extra' => ['kariricode' => ['providers' => [ConfiguredProvider::class]]]],
            installed: ['packages' => [
                self::package('acme/zeta', [self::ROUTER], require: ['acme/alpha' => '^1.0', 'php' => '^8.4']),
                self::package('acme/alpha', [self::CACHE]),
                self::package('acme/plain', []),
            ]],
        );

        $manifest = PackageManifest::fromComposer($base);

        self::assertSame(['acme/alpha' => [self::CACHE], 'acme/zeta' => [self::ROUTER], 'acme/shop' => [ConfiguredProvider::class]], $manifest->packages);
        self::assertSame([self::CACHE, self::ROUTER, ConfiguredProvider::class], $manifest->providerClasses());
    }

    #[Test]
    public function theDependencyOrderHoldsAcrossAPackageWithoutProvidersAndACycle(): void
    {
        $base = $this->application(
            root: [],
            installed: ['packages' => [
                self::package('acme/app-kit', [self::ROUTER], require: ['acme/bridge' => '*']),
                self::package('acme/bridge', [], require: ['acme/store' => '*', 'acme/app-kit' => '*']),
                self::package('acme/store', [self::CACHE]),
            ]],
        );

        self::assertSame(['acme/store', 'acme/app-kit'], array_keys(PackageManifest::fromComposer($base)->packages));
    }

    #[Test]
    public function theListOfComposerOneIsReadToo(): void
    {
        $base = $this->application(root: ['name' => 'acme/shop'], installed: [self::package('acme/cache', ['\\' . self::CACHE])]);

        self::assertSame(['acme/cache' => [self::CACHE]], PackageManifest::fromComposer($base)->packages, 'a leading backslash is dropped');
    }

    #[Test]
    public function anApplicationWithoutANameDeclaresItsProvidersAsTheRootPackage(): void
    {
        $base = $this->application(root: ['extra' => ['kariricode' => ['providers' => [self::ROUTER]]]], installed: ['packages' => []]);

        self::assertSame(['__root__' => [self::ROUTER]], PackageManifest::fromComposer($base)->packages);
    }

    #[Test]
    public function dontDiscoverKeepsTheNamedPackagesOut(): void
    {
        $base = $this->application(
            root: ['extra' => ['kariricode' => ['dont-discover' => ['acme/cache']]]],
            installed: ['packages' => [self::package('acme/cache', [self::CACHE]), self::package('acme/router', [self::ROUTER])]],
        );

        self::assertSame(['acme/router' => [self::ROUTER]], PackageManifest::fromComposer($base)->packages);
    }

    #[Test]
    public function anAsteriskKeepsEveryPackageOutButTheApplication(): void
    {
        $base = $this->application(
            root: ['name' => 'acme/shop', 'extra' => ['kariricode' => ['dont-discover' => ['*'], 'providers' => [self::CACHE]]]],
            installed: ['packages' => [self::package('acme/router', [self::ROUTER])]],
        );

        self::assertSame(['acme/shop' => [self::CACHE]], PackageManifest::fromComposer($base)->packages);
    }

    #[Test]
    public function theVendorDirectoryOfTheConfigIsRead(): void
    {
        $relative = $this->application(root: ['config' => ['vendor-dir' => 'lib/']], installed: ['packages' => [self::package('acme/cache', [self::CACHE])]], vendor: 'lib');
        $absolute = $this->directory();
        mkdir($absolute . '/app');
        $this->application(root: [], installed: ['packages' => [self::package('acme/router', [self::ROUTER])]], base: $absolute . '/app', vendor: '../deps');
        self::write($absolute . '/app/composer.json', ['config' => ['vendor-dir' => $absolute . '/app/../deps']]);

        self::assertSame([self::CACHE], PackageManifest::fromComposer($relative)->providerClasses());
        self::assertSame([self::ROUTER], PackageManifest::fromComposer($absolute . '/app')->providerClasses());
    }

    #[Test]
    public function providersAreBuiltInBootOrder(): void
    {
        $base = $this->application(root: [], installed: ['packages' => [self::package('acme/cache', [self::CACHE]), self::package('acme/router', [self::ROUTER])]]);

        $providers = PackageManifest::fromComposer($base)->providers();

        self::assertSame([self::CACHE, self::ROUTER], array_map(static fn(ServiceProvider $provider): string => $provider::class, $providers));
    }

    #[Test]
    public function anInstanceTheApplicationGivesTakesThePlaceOfItsClassAndTheRestFollow(): void
    {
        $base = $this->application(
            root: [],
            installed: ['packages' => [self::package('acme/db', [ConfiguredProvider::class]), self::package('acme/router', [self::ROUTER])]],
        );
        $configured = new ConfiguredProvider('mysql://db/shop');
        $own = new DiscoveredCacheProvider();

        $providers = PackageManifest::fromComposer($base)->providers($own, $configured);

        self::assertSame($configured, $providers[0]);
        self::assertInstanceOf(DiscoveredRouterProvider::class, $providers[1]);
        self::assertSame($own, $providers[2]);
        self::assertCount(3, $providers);
    }

    #[Test]
    #[Group('fail-closed')]
    public function twoInstancesOfOneClassAreRefused(): void
    {
        $base = $this->application(root: [], installed: ['packages' => []]);

        try {
            PackageManifest::fromComposer($base)->providers(new DiscoveredCacheProvider(), new DiscoveredCacheProvider());
            self::fail('Two instances of one provider class were taken.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::DuplicateProvider, $error->errorCode);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDeclaredProviderThatCannotBeBuiltStopsTheBoot(): void
    {
        $cases = [
            'Acme\\Missing\\CacheProvider' => ['classMissing', 'The package "acme/odd" declares the provider "Acme\\\\Missing\\\\CacheProvider", which does not exist.'],
            \stdClass::class => ['notAProvider', 'The package "acme/odd" declares "stdClass", which is not a kariricode/contract ServiceProvider.'],
            AbstractDeclaredProvider::class => ['notAProvider', 'is not a kariricode/contract ServiceProvider.'],
            ConfiguredProvider::class => ['unconfigured', 'whose constructor needs arguments: build it in the application with its configuration'],
        ];

        foreach ($cases as $class => [$rule, $message]) {
            $base = $this->application(root: [], installed: ['packages' => [self::package('acme/odd', [$class])]]);

            try {
                PackageManifest::fromComposer($base)->providers();
                self::fail($rule . ': the provider was built.');
            } catch (UndiscoverableProviderException $error) {
                self::assertSame(FrameworkCode::UndiscoverableProvider, $error->errorCode, $rule);
                self::assertSame(['acme/odd', $class], [$error->package, $error->provider], $rule);
                self::assertStringContainsString($message, $error->getMessage(), $rule);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatIsNoClassNameIsRefusedWhenTheManifestIsRead(): void
    {
        foreach (['not a class', 42, '1Starts\\WithADigit', ''] as $entry) {
            $base = $this->application(root: [], installed: ['packages' => [self::package('acme/odd', [$entry])]]);

            $this->assertUndiscoverable(static fn(): PackageManifest => PackageManifest::fromComposer($base), 'acme/odd');
        }

        $base = $this->application(root: [], installed: ['packages' => [['name' => 'acme/odd', 'extra' => ['kariricode' => ['providers' => 'Acme\\Provider']]]]]);
        $this->assertUndiscoverable(static fn(): PackageManifest => PackageManifest::fromComposer($base), 'acme/odd');

        $base = $this->application(root: [], installed: ['packages' => [['name' => 'acme/odd', 'extra' => ['kariricode' => ['providers' => ['a' => self::CACHE]]]]]]);
        $this->assertUndiscoverable(static fn(): PackageManifest => PackageManifest::fromComposer($base), 'acme/odd');
    }

    #[Test]
    #[Group('fail-closed')]
    public function missingComposerFilesAreReportedWithTheirPathOutsideTheMessage(): void
    {
        $empty = $this->directory();
        $this->assertUnreadable(static fn(): PackageManifest => PackageManifest::fromComposer($empty), $empty . '/composer.json', "The application has no composer.json at its base path.");

        self::write($empty . '/composer.json', []);
        $this->assertUnreadable(
            static fn(): PackageManifest => PackageManifest::fromComposer($empty),
            $empty . '/vendor/composer/installed.json',
            "Composer's installed.json is missing: install the dependencies with Composer first.",
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function composerFilesThatAreNotJsonOrNotComposersLayoutAreRefused(): void
    {
        $base = $this->application(root: [], installed: ['packages' => []]);
        $installed = $base . '/vendor/composer/installed.json';
        $root = $base . '/composer.json';
        $notJson = 'A Composer file the package manifest reads is not valid JSON.';
        $malformed = 'A Composer file the package manifest reads does not have the layout Composer writes.';

        foreach ([[$installed, '{"packages": ['], [$root, 'composer']] as [$file, $contents]) {
            file_put_contents($file, $contents);
            $this->assertUnreadable(static fn(): PackageManifest => PackageManifest::fromComposer($base), $file, $notJson);
            self::write($file, []);
        }

        foreach ([[$installed, '"a string"'], [$installed, '{"packages": {"a": {}}}'], [$installed, '{"packages": ["acme/cache"]}'], [$installed, '[{"version": "1.0.0"}]'], [$installed, '{"dev": true}'], [$root, '{"extra": {"kariricode": {"dont-discover": "acme/cache"}}}'], [$root, '{"extra": {"kariricode": {"dont-discover": [7]}}}']] as [$file, $contents]) {
            file_put_contents($file, $contents);
            $this->assertUnreadable(static fn(): PackageManifest => PackageManifest::fromComposer($base), $file, $malformed);
            self::write($file, $file === $installed ? ['packages' => []] : []);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aComposerFileTheProcessCannotReadIsReportedAsSuch(): void
    {
        $base = $this->application(root: [], installed: ['packages' => []]);
        chmod($base . '/vendor/composer/installed.json', 0o000);

        if (is_readable($base . '/vendor/composer/installed.json')) {
            self::markTestSkipped('this user reads a file whatever its mode, as root does');
        }

        $this->assertUnreadable(
            static fn(): PackageManifest => PackageManifest::fromComposer($base),
            $base . '/vendor/composer/installed.json',
            'A Composer file the package manifest reads cannot be read: give the process read access to it.',
        );
    }

    #[Test]
    public function theCacheIsWrittenAndReadWhileTheInstalledPackagesStayTheSame(): void
    {
        $this->expectOutputString('');   // the warning of the missing cache file stays silent
        $base = $this->application(root: [], installed: ['packages' => [self::package('acme/cache', [self::CACHE])]]);
        $cache = $base . '/var/packages.json';
        mkdir($base . '/var');

        $built = PackageManifest::cached($base, $cache);
        $written = json_decode((string) file_get_contents($cache), true, 8, JSON_THROW_ON_ERROR);

        self::assertSame(['layout' => 1, 'stamp' => $built->stamp, 'packages' => ['acme/cache' => [self::CACHE]]], $written);
        self::assertSame([], glob($base . '/var/*.tmp'), 'the temporary file is renamed over the cache');

        $tampered = ['layout' => 1, 'stamp' => $built->stamp, 'packages' => ['acme/cache' => [self::ROUTER]]];
        self::write($cache, $tampered);
        self::assertSame(['acme/cache' => [self::ROUTER]], PackageManifest::cached($base, $cache)->packages, 'a fresh cache is read, not rebuilt');
    }

    #[Test]
    public function aStaleOrDamagedCacheIsBuiltAgain(): void
    {
        $base = $this->application(root: [], installed: ['packages' => [self::package('acme/cache', [self::CACHE])]]);
        $cache = $base . '/packages.json';
        $stamp = PackageManifest::cached($base, $cache)->stamp;
        $damaged = [
            'not json' => '{',
            'not an object' => '"cache"',
            'another layout' => json_encode(['layout' => 2, 'stamp' => $stamp, 'packages' => []]),
            'another stamp' => json_encode(['layout' => 1, 'stamp' => '1:2:3:4', 'packages' => ['acme/cache' => [self::ROUTER]]]),
            'no packages' => json_encode(['layout' => 1, 'stamp' => $stamp]),
            'packages that are no array' => json_encode(['layout' => 1, 'stamp' => $stamp, 'packages' => 'none']),
            'a package that is no name' => json_encode(['layout' => 1, 'stamp' => $stamp, 'packages' => [[self::ROUTER]]]),
            'classes that are no list' => json_encode(['layout' => 1, 'stamp' => $stamp, 'packages' => ['acme/cache' => self::ROUTER]]),
            'an empty list' => json_encode(['layout' => 1, 'stamp' => $stamp, 'packages' => ['acme/cache' => []]]),
            'an entry that is no class name' => json_encode(['layout' => 1, 'stamp' => $stamp, 'packages' => ['acme/cache' => [self::ROUTER, 'no class']]]),
        ];

        foreach ($damaged as $case => $contents) {
            file_put_contents($cache, (string) $contents);

            self::assertSame(['acme/cache' => [self::CACHE]], PackageManifest::cached($base, $cache)->packages, $case);
        }

        $installed = $base . '/vendor/composer/installed.json';
        self::write($installed, ['packages' => [self::package('acme/router', [self::ROUTER])]]);

        self::assertSame(['acme/router' => [self::ROUTER]], PackageManifest::cached($base, $cache)->packages, 'a new installed.json makes a new stamp');
    }

    /** A deployment that sets one time on every file and keeps the cache file booted with the providers of the version before. */
    #[Group('fail-closed')]
    #[Test]
    public function aChangeThatKeepsTheSizeAndTheTimeOfAFileMakesANewStamp(): void
    {
        $changes = [
            'composer.json' => ['composer.json', ['name' => 'acme/shoq', 'extra' => ['kariricode' => ['providers' => [self::ROUTER]]]], 'acme/shoq'],
            'installed.json' => ['vendor/composer/installed.json', ['packages' => [self::package('acme/cachf', [self::CACHE])]], 'acme/cachf'],
        ];

        foreach ($changes as $case => [$relative, $contents, $package]) {
            $base = $this->application(
                root: ['name' => 'acme/shop', 'extra' => ['kariricode' => ['providers' => [self::ROUTER]]]],
                installed: ['packages' => [self::package('acme/cache', [self::CACHE])]],
            );
            $cache = $base . '/packages.json';
            $file = $base . '/' . $relative;
            $before = PackageManifest::cached($base, $cache)->stamp;
            [$size, $time] = [filesize($file), filemtime($file)];
            self::write($file, $contents);
            touch($file, (int) $time);
            clearstatcache();

            self::assertSame([$size, $time], [filesize($file), filemtime($file)], $case . ': the fixture changes what it says');
            self::assertNotSame($before, PackageManifest::cached($base, $cache)->stamp, $case);
            self::assertArrayHasKey($package, PackageManifest::cached($base, $cache)->packages, $case);
        }
    }

    /** A cache file that a build writes for a read-only image stays good on every host. */
    #[Test]
    public function aFileThatOnlyGetsAnotherTimeKeepsItsStamp(): void
    {
        $base = $this->application(root: [], installed: ['packages' => [self::package('acme/cache', [self::CACHE])]]);
        $cache = $base . '/packages.json';
        $before = PackageManifest::cached($base, $cache)->stamp;

        foreach (['composer.json', 'vendor/composer/installed.json'] as $file) {
            touch($base . '/' . $file, 1_000_000_000);
        }

        clearstatcache();
        self::assertSame($before, PackageManifest::cached($base, $cache)->stamp);
    }

    #[Test]
    public function theWarningsOfTheFilesystemCallsReachNoLog(): void
    {
        $base = $this->application(root: [], installed: ['packages' => []]);
        $log = $base . '/php-errors.log';
        $settings = ['log_errors' => ini_set('log_errors', '1'), 'error_log' => ini_set('error_log', $log), 'display_errors' => ini_set('display_errors', '0')];
        $reporting = error_reporting(E_ALL);   // PHP's own handler would log every warning that reaches it

        try {
            PackageManifest::cached($base, $base . '/packages.json');   // the cache file does not exist yet

            try {
                PackageManifest::cached($base, $base . '/missing/packages.json');
            } catch (ManifestUnwritableException) {
                // the failure is the exception; the warnings stay out of the log
            }
        } finally {
            error_reporting($reporting);

            foreach ($settings as $setting => $value) {
                ini_set($setting, (string) $value);
            }
        }

        self::assertFileDoesNotExist($log);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCacheThatCannotBeWrittenStopsTheBoot(): void
    {
        $this->expectOutputString('');   // the warnings of the failed writes stay silent
        $base = $this->application(root: [], installed: ['packages' => []]);
        mkdir($base . '/a-directory');

        foreach ([$base . '/missing/packages.json', $base . '/a-directory'] as $file) {
            try {
                PackageManifest::cached($base, $file);
                self::fail('The cache was taken as written.');
            } catch (ManifestUnwritableException $error) {
                self::assertSame(FrameworkCode::ManifestUnwritable, $error->errorCode);
                self::assertSame($file, $error->cacheFile);
                self::assertStringNotContainsString($base, $error->getMessage(), 'no path in the message');
            }
        }

        self::assertSame([], glob($base . '/*.tmp'), 'a temporary file that could not be renamed is removed');
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed>  $root
     * @param array<array-key, mixed> $installed
     */
    private function application(array $root, array $installed, string $vendor = 'vendor', ?string $base = null): string
    {
        $base ??= $this->directory();
        @mkdir($base . '/' . $vendor . '/composer', 0o777, true);
        self::write($base . '/composer.json', $root);
        self::write($base . '/' . $vendor . '/composer/installed.json', $installed);

        return $base;
    }

    private function directory(): string
    {
        $directory = sys_get_temp_dir() . '/kariricode-manifest-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->made[] = $directory;

        return $directory;
    }

    /**
     * @param list<mixed>          $providers
     * @param array<string, string> $require
     *
     * @return array<string, mixed>
     */
    private static function package(string $name, array $providers, array $require = []): array
    {
        return ['name' => $name, 'version' => '1.0.0', 'require' => $require, 'extra' => ['kariricode' => ['providers' => $providers]]];
    }

    /** @param array<array-key, mixed> $data */
    private static function write(string $file, array $data): void
    {
        file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /** @param \Closure(): PackageManifest $read */
    private function assertUndiscoverable(\Closure $read, string $package): void
    {
        try {
            $read();
            self::fail('The entry was taken for a class name.');
        } catch (UndiscoverableProviderException $error) {
            self::assertSame(FrameworkCode::UndiscoverableProvider, $error->errorCode);
            self::assertSame($package, $error->package);
            self::assertSame('[FW_9306] The package "' . $package . '" declares a provider that is not a class name.', $error->getMessage());
        }
    }

    /** @param \Closure(): PackageManifest $read */
    private function assertUnreadable(\Closure $read, string $file, string $message): void
    {
        try {
            $read();
            self::fail('The Composer file was read.');
        } catch (ManifestUnreadableException $error) {
            self::assertSame(FrameworkCode::ManifestUnreadable, $error->errorCode);
            self::assertSame($file, $error->composerFile);
            self::assertSame('[FW_9305] ' . $message, $error->getMessage());
        }
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach ((scandir($path) === false ? [] : scandir($path)) as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    self::remove($path . '/' . $entry);
                }
            }

            rmdir($path);

            return;
        }

        @chmod($path, 0o600);
        unlink($path);
    }
}
