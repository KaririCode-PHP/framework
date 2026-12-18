<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Application;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Application\BootReport;
use KaririCode\Framework\Core\Application\RegistrationContainer;
use KaririCode\Framework\Core\State\SystemClock;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\AlreadyBootedException;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\ProviderException;
use KaririCode\Framework\Tests\Support\AlphaProvider;
use KaririCode\Framework\Tests\Support\ArrayContainer;
use KaririCode\Framework\Tests\Support\BetaProvider;
use KaririCode\Framework\Tests\Support\FrozenClock;
use KaririCode\Framework\Tests\Support\GammaProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

#[CoversClass(Application::class)]
#[CoversClass(BootReport::class)]
#[CoversClass(RegistrationContainer::class)]
#[UsesClass(SystemClock::class)]
final class ApplicationTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $log;

    private ArrayContainer $container;

    #[\Override]
    protected function setUp(): void
    {
        $this->log = new \ArrayObject();
        $this->container = new ArrayContainer();
    }

    // ── Creation ─────────────────────────────────────────────────────────

    #[Test]
    public function theBasePathIsKeptCanonical(): void
    {
        $application = $this->application(basePath: __DIR__ . '/../Application/./');

        self::assertSame((string) realpath(__DIR__), $application->basePath);
        self::assertSame(Environment::Testing, $application->environment);
        self::assertSame($this->container, $application->container);
    }

    #[Test]
    #[DataProvider('unusableBasePaths')]
    #[Group('fail-closed')]
    public function aBasePathThatIsNoReadableDirectoryIsRefused(string $path): void
    {
        try {
            $this->application(basePath: $path);
            self::fail('The base path was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidBasePath, $error->errorCode);
            self::assertSame('[FW_9300] The base path must be an absolute path to a readable directory.', $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unusableBasePaths(): iterable
    {
        yield 'empty' => [''];
        yield 'relative' => ['tests'];
        yield 'relative with a dot' => ['./tests'];
        yield 'missing' => [__DIR__ . '/no-such-directory'];
        yield 'a file' => [__FILE__];
        yield 'a NUL byte' => [__DIR__ . "\0/x"];
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryThatIsNoProviderIsRefused(): void
    {
        try {
            Application::create(
                basePath: __DIR__,
                environment: Environment::Testing,
                container: $this->container,
                /** @phpstan-ignore argument.type (a class name where an instance belongs is the point) */
                providers: [new AlphaProvider($this->log), AlphaProvider::class],
            );
            self::fail('A class name was taken for a provider.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::NotAProvider, $error->errorCode);
            self::assertSame('[FW_9301] Provider #2 is string, not a KaririCode\Contract\DI\ServiceProvider.', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEntryIsCountedByPositionEvenUnderAKey(): void
    {
        try {
            Application::create(
                basePath: __DIR__,
                environment: Environment::Testing,
                container: $this->container,
                /** @phpstan-ignore argument.type (a keyed list with a wrong entry is the point) */
                providers: ['cache' => new AlphaProvider($this->log), 'routes' => 'App\\RouteProvider'],
            );
            self::fail('The entry was accepted.');
        } catch (ConfigurationException $error) {
            self::assertStringContainsString('Provider #2 is string', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProviderListedTwiceIsRefused(): void
    {
        try {
            $this->application(providers: [new AlphaProvider($this->log), new BetaProvider($this->log), new AlphaProvider($this->log)]);
            self::fail('The duplicate was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::DuplicateProvider, $error->errorCode);
            self::assertStringContainsString('"KaririCode\\\\Framework\\\\Tests\\\\Support\\\\AlphaProvider" is listed twice', $error->getMessage());
        }
    }

    #[Test]
    public function providersKeepTheirOrderAndLoseTheirKeys(): void
    {
        $alpha = new AlphaProvider($this->log);
        $beta = new BetaProvider($this->log);

        $application = Application::create(
            basePath: __DIR__,
            environment: Environment::Testing,
            container: $this->container,
            /** @phpstan-ignore argument.type (keys where a list belongs is the point) */
            providers: ['b' => $beta, 'a' => $alpha],
        );

        self::assertSame([$beta, $alpha], $application->providers);
    }

    // ── Boot ─────────────────────────────────────────────────────────────

    #[Test]
    public function everyProviderRegistersBeforeAnyBoots(): void
    {
        $this->application(providers: [new AlphaProvider($this->log), new BetaProvider($this->log), new GammaProvider($this->log)])->boot();

        self::assertSame(
            ['AlphaProvider register', 'BetaProvider register', 'GammaProvider register', 'AlphaProvider boot', 'BetaProvider boot', 'GammaProvider boot'],
            $this->log->getArrayCopy(),
        );
    }

    #[Test]
    public function theReportNamesTheEnvironmentAndTheProvidersInOrder(): void
    {
        $report = $this->application(providers: [new GammaProvider($this->log), new AlphaProvider($this->log)])->boot();

        self::assertSame(Environment::Testing, $report->environment);
        self::assertSame([GammaProvider::class, AlphaProvider::class], $report->providers);
        self::assertGreaterThanOrEqual(0.0, $report->durationMs);
        self::assertLessThan(10_000.0, $report->durationMs, 'milliseconds, not seconds or nanoseconds');
    }

    #[Test]
    public function theApplicationItsEnvironmentAndItsReportAreBound(): void
    {
        $application = $this->application(environment: Environment::Staging);
        $report = $application->boot();

        self::assertSame($application, $this->container->get(Application::class));
        self::assertSame(Environment::Staging, $this->container->get(Environment::class));
        self::assertSame($report, $this->container->get(BootReport::class));
        self::assertSame(
            ['has ' . Application::class, 'instance ' . Application::class, 'instance ' . Environment::class, 'has ' . ClockInterface::class, 'instance ' . ClockInterface::class, 'instance ' . BootReport::class],
            array_slice($this->container->log, 0, 6),
        );
    }

    #[Test]
    public function theBootBindsOneSystemClockThatEveryProviderShares(): void
    {
        $this->application()->boot();
        $clock = $this->container->get(ClockInterface::class);

        self::assertInstanceOf(ClockInterface::class, $clock);
        self::assertEqualsWithDelta(time(), $clock->now()->getTimestamp(), 2.0, 'the wall clock');
    }

    #[Test]
    public function aClockTheContainerHoldsIsKept(): void
    {
        $frozen = new FrozenClock(new \DateTimeImmutable('2026-12-18T09:00:00Z'));
        $this->container->instance(ClockInterface::class, $frozen);
        $this->application()->boot();

        self::assertSame($frozen, $this->container->get(ClockInterface::class));
        self::assertNotContains('instance ' . ClockInterface::class, array_slice($this->container->log, 2), 'the boot binds no second clock');
    }

    #[Test]
    public function providersBindThroughTheRegistrationContainerAndBootWithEveryBindingInPlace(): void
    {
        $seen = null;
        $alpha = new AlphaProvider($this->log, static function (BindableContainer $container): void {
            self::assertInstanceOf(RegistrationContainer::class, $container);
            self::assertFalse($container->has('greeting'), 'beta has not registered yet');
        }, function () use (&$seen): void {
            $seen = $this->container->get('greeting'); // bound by beta, listed after alpha
        });
        $beta = new BetaProvider($this->log, static function (BindableContainer $container): void {
            $container->bind('greeting', static fn(): string => 'hello', singleton: true);
        });

        $this->application(providers: [$alpha, $beta])->boot();

        self::assertSame('hello', $seen);
    }

    #[Test]
    public function aFactoryThatCapturedTheRegistrationContainerResolvesAfterTheBoot(): void
    {
        $provider = new AlphaProvider($this->log, static function (BindableContainer $container): void {
            $container->instance('name', 'kariricode');
            $container->bind('greeting', static fn(): string => 'hello ' . self::string($container->get('name')));
        });

        $this->application(providers: [$provider])->boot();

        self::assertSame('hello kariricode', $this->container->get('greeting'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aServiceResolvedWhileProvidersRegisterStopsTheBoot(): void
    {
        $alpha = new AlphaProvider($this->log, static function (BindableContainer $container): void {
            $container->get('cache');
        });

        try {
            $this->application(providers: [$alpha, new BetaProvider($this->log)])->boot();
            self::fail('get() during register() was allowed.');
        } catch (ProviderException $error) {
            self::assertSame(FrameworkCode::RegistrationFailed, $error->errorCode);
            $previous = $error->getPrevious();
            self::assertInstanceOf(ConfigurationException::class, $previous);
            self::assertSame(FrameworkCode::ResolvedWhileRegistering, $previous->errorCode);
            self::assertStringContainsString('"cache" was resolved while providers were registering', $previous->getMessage());
        }

        self::assertSame(['AlphaProvider register'], $this->log->getArrayCopy(), 'beta never registered, nothing booted');
        self::assertNotContains('get cache', $this->container->log, 'the container was never asked');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProviderThatFailsToRegisterStopsTheBootBeforeAnyBoot(): void
    {
        $cause = new \DomainException('the DSN is missing');
        $beta = new BetaProvider($this->log, static function () use ($cause): void {
            throw $cause;
        });

        try {
            $this->application(providers: [new AlphaProvider($this->log), $beta, new GammaProvider($this->log)])->boot();
            self::fail('The failure was swallowed.');
        } catch (ProviderException $error) {
            self::assertSame(FrameworkCode::RegistrationFailed, $error->errorCode);
            self::assertSame($cause, $error->getPrevious());
            self::assertStringContainsString('"KaririCode\\\\Framework\\\\Tests\\\\Support\\\\BetaProvider" failed while registering', $error->getMessage());
            self::assertStringNotContainsString('DSN', $error->getMessage());
        }

        self::assertSame(['AlphaProvider register', 'BetaProvider register'], $this->log->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProviderThatFailsToBootStopsTheBoot(): void
    {
        $cause = new \DomainException('no route file');
        $beta = new BetaProvider($this->log, null, static function () use ($cause): void {
            throw $cause;
        });

        try {
            $this->application(providers: [new AlphaProvider($this->log), $beta, new GammaProvider($this->log)])->boot();
            self::fail('The failure was swallowed.');
        } catch (ProviderException $error) {
            self::assertSame(FrameworkCode::BootFailed, $error->errorCode);
            self::assertSame($cause, $error->getPrevious());
        }

        self::assertSame(
            ['AlphaProvider register', 'BetaProvider register', 'GammaProvider register', 'AlphaProvider boot', 'BetaProvider boot'],
            $this->log->getArrayCopy(),
        );
        self::assertFalse($this->container->has(BootReport::class), 'no report for a boot that did not finish');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aContainerBootsOneApplicationOnce(): void
    {
        $application = $this->application(providers: [new AlphaProvider($this->log)]);
        $application->boot();

        foreach ([$application, $this->application()] as $again) {
            try {
                $again->boot();
                self::fail('The container booted twice.');
            } catch (ConfigurationException $error) {
                self::assertSame(FrameworkCode::AlreadyBooted, $error->errorCode);
            }
        }

        self::assertSame(['AlphaProvider register', 'AlphaProvider boot'], $this->log->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailedBootCannotBeRetriedOnTheSameContainer(): void
    {
        $beta = new BetaProvider($this->log, static function (): void {
            throw new \DomainException('down');
        });
        $application = $this->application(providers: [$beta]);

        try {
            $application->boot();
        } catch (ProviderException) {
        }

        $this->expectExceptionObject(AlreadyBootedException::onThisContainer());

        $application->boot();
    }

    #[Test]
    public function anotherContainerBootsTheSameProvidersAgain(): void
    {
        $providers = [new AlphaProvider($this->log)];
        $this->application(providers: $providers)->boot();

        Application::create(basePath: __DIR__, environment: Environment::Testing, container: new ArrayContainer(), providers: $providers)->boot();

        self::assertSame(['AlphaProvider register', 'AlphaProvider boot', 'AlphaProvider register', 'AlphaProvider boot'], $this->log->getArrayCopy());
    }

    // ── Paths ────────────────────────────────────────────────────────────

    #[Test]
    public function pathsAreJoinedToTheBasePath(): void
    {
        $application = $this->application();
        $base = (string) realpath(__DIR__);

        self::assertSame($base, $application->path());
        self::assertSame($base . DIRECTORY_SEPARATOR . 'storage/cache', $application->path('storage/cache'));
        self::assertSame($base . DIRECTORY_SEPARATOR . 'a..b/.env', $application->path('a..b/.env'));
    }

    #[Test]
    #[DataProvider('pathsOutside')]
    #[Group('fail-closed')]
    public function aPathThatLeavesTheBasePathIsRefused(string $relative): void
    {
        try {
            $this->application()->path($relative);
            self::fail('The path was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidPath, $error->errorCode);
            self::assertStringNotContainsString('etc', $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function pathsOutside(): iterable
    {
        yield 'absolute' => ['/etc/passwd'];
        yield 'absolute with a backslash' => ['\\etc\\passwd'];
        yield 'a drive' => ['C:etc'];
        yield 'a parent segment' => ['../etc'];
        yield 'a parent segment inside' => ['storage/../../etc'];
        yield 'a parent segment with backslashes' => ['storage\\..\\..\\etc'];
        yield 'a trailing parent segment' => ['storage/..'];
        yield 'a NUL byte' => ["storage\0etc"];
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** @param list<ServiceProvider> $providers */
    private function application(string $basePath = __DIR__, Environment $environment = Environment::Testing, array $providers = []): Application
    {
        return Application::create(basePath: $basePath, environment: $environment, container: $this->container, providers: $providers);
    }

    private static function string(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
