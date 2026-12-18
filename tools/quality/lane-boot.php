<?php

declare(strict_types=1);

/*
 * Instruction lane framework-boot (KaririCode Specification 4.8.1 §13.4,
 * ADR-021): the boot each request pays under PHP-FPM, where the process
 * starts the application again for every request. Devkit passes the
 * number of passes in $argv[1] and counts the instructions of one steady
 * pass. A pass boots 100 applications: each reads the package manifest
 * from its cache, builds the eight providers seven packages and the
 * application declare, and registers and boots them on a
 * kariricode/dependency-injection Container.
 */

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Enum\Environment;

require __DIR__ . '/../../vendor/autoload.php';

const LANE_BOOTS = 100;

abstract class LaneProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->instance(static::class, ['enabled' => true, 'ttl' => 60]);
    }

    public function boot(): void {}
}

final class LaneCacheProvider extends LaneProvider {}

final class LaneLogProvider extends LaneProvider {}

final class LaneRouterProvider extends LaneProvider {}

final class LaneTenancyProvider extends LaneProvider {}

final class LaneValidatorProvider extends LaneProvider {}

final class LaneSanitizerProvider extends LaneProvider {}

final class LaneQueueProvider extends LaneProvider {}

final class LaneAppProvider extends LaneProvider {}

$base = sys_get_temp_dir() . '/kariricode-lane-boot-' . getmypid();
$packages = [
    'kariricode/cache' => LaneCacheProvider::class,
    'kariricode/logging' => LaneLogProvider::class,
    'kariricode/router' => LaneRouterProvider::class,
    'kariricode/tenancy' => LaneTenancyProvider::class,
    'kariricode/validator' => LaneValidatorProvider::class,
    'kariricode/sanitizer' => LaneSanitizerProvider::class,
    'kariricode/queue' => LaneQueueProvider::class,
];
$installed = [];

foreach ($packages as $name => $provider) {
    $installed[] = ['name' => $name, 'version' => '1.0.0', 'require' => ['kariricode/contract' => '^2.17'], 'extra' => ['kariricode' => ['providers' => [$provider]]]];
}

if (!is_dir($base . '/vendor/composer')) {
    mkdir($base . '/vendor/composer', 0o700, true);
}

file_put_contents($base . '/composer.json', json_encode(['name' => 'lane/app', 'extra' => ['kariricode' => ['providers' => [LaneAppProvider::class]]]], JSON_THROW_ON_ERROR));
file_put_contents($base . '/vendor/composer/installed.json', json_encode(['packages' => $installed, 'dev' => false], JSON_THROW_ON_ERROR));
$cache = $base . '/packages.json';
PackageManifest::cached($base, $cache);

$passes = max(1, (int) ($argv[1] ?? 1));
$booted = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $booted = 0;

    for ($boot = 0; $boot < LANE_BOOTS; ++$boot) {
        $providers = PackageManifest::cached($base, $cache)->providers();
        $booted += count(Application::create(basePath: $base, environment: Environment::Production, container: new Container(), providers: $providers)->boot()->providers);
    }
}

array_map(unlink(...), [$cache, $base . '/vendor/composer/installed.json', $base . '/composer.json']);
rmdir($base . '/vendor/composer');
rmdir($base . '/vendor');
rmdir($base);

if ($booted !== LANE_BOOTS * 8) {
    fwrite(STDERR, "framework-boot: a lane total is off\n");
    exit(1);
}
