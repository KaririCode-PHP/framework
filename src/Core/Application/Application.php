<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Application;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use Psr\Clock\ClockInterface;
use KaririCode\Framework\Core\State\SystemClock;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\AlreadyBootedException;
use KaririCode\Framework\Exception\BootFailedException;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\DuplicateProviderException;
use KaririCode\Framework\Exception\InvalidBasePathException;
use KaririCode\Framework\Exception\InvalidPathException;
use KaririCode\Framework\Exception\NotAProviderException;
use KaririCode\Framework\Exception\ProviderException;
use KaririCode\Framework\Exception\RegistrationFailedException;

// ── Application ──────────────────────────────────────────────────────
// The composition root: a base path, an environment, a container and
// the providers that configure it, booted in two phases.
// ─────────────────────────────────────────────────────────────────────

/**
 * Boots an application on any kariricode/contract BindableContainer
 * (kariricode/dependency-injection's Container implements it), with the
 * ServiceProvider each KaririCode component ships. boot() runs every
 * provider's register() first, through a RegistrationContainer that
 * refuses get() so no provider depends on the order of the list, and
 * then every provider's boot(), with all bindings in place. A provider
 * that throws stops the boot with ProviderException, its exception kept
 * as the previous one. Nothing is looked up by class name and nothing
 * degrades silently: the application is built from the objects given.
 *
 * Preconditions: the base path is an absolute path to a readable
 * directory; each provider is a ServiceProvider listed once. A container
 * boots one application once.
 *
 * Thread-safety: boot() runs before the application serves; afterwards
 * the application is immutable and the container is only read, as the
 * BindableContainer contract asks of runtimes that reuse the process.
 *
 * Side effects: boot() binds the application, its Environment and its
 * BootReport in the container under their classes, and a PSR-20
 * ClockInterface reading the system clock unless the container has one,
 * so every provider shares one clock and a test freezes them all; it runs
 * every provider's register() and boot().
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\Contract\DI\ServiceProvider;
 * use KaririCode\DependencyInjection\Core\Container;
 * use KaririCode\Framework\Core\Application\Application;
 * use KaririCode\Framework\Enum\Environment;
 *
 * $mailer = new class implements ServiceProvider {
 *     public function register(BindableContainer $container): void
 *     {
 *         $container->instance('mail.sender', 'orders@shop.test');
 *     }
 *
 *     public function boot(): void {}
 * };
 * $container = new Container();
 * $application = Application::create(__DIR__, Environment::Testing, $container, [$mailer]);
 * $report = $application->boot();
 *
 * assert($container->get('mail.sender') === 'orders@shop.test');
 * assert($report->providers === [$mailer::class]);
 * ```
 *
 * References: ADR-001; ADR-003; ADR-021 (discovery and the shared
 * clock); kariricode/contract ADR-005 (service providers); PSR-20;
 * KaririCode Specification 4.8.1 §12, §31; Mark Seemann, "Composition
 * Root" (2011).
 *
 * @api
 */
final readonly class Application
{
    /** @param list<ServiceProvider> $providers */
    private function __construct(
        public string $basePath,
        public Environment $environment,
        public BindableContainer $container,
        public array $providers,
    ) {}

    /**
     * @param list<ServiceProvider> $providers registered and booted in this order
     *
     * @throws ConfigurationException 9300 for the base path, 9301 or 9302 for the providers
     */
    public static function create(string $basePath, Environment $environment, BindableContainer $container, array $providers = []): self
    {
        return new self(
            basePath: self::directory($basePath),
            environment: $environment,
            container: $container,
            providers: self::providers($providers),
        );
    }

    /**
     * @throws ConfigurationException 9310 when the container has booted an application already
     * @throws ProviderException 9312 or 9313 when a provider throws
     */
    public function boot(): BootReport
    {
        if ($this->container->has(self::class)) {
            throw AlreadyBootedException::onThisContainer();
        }

        $started = microtime(true);
        $this->container->instance(self::class, $this);
        $this->container->instance(Environment::class, $this->environment);

        if (!$this->container->has(ClockInterface::class)) {
            $this->container->instance(ClockInterface::class, new SystemClock());
        }
        $this->registerAll();
        $this->bootAll();

        $report = new BootReport(
            environment: $this->environment,
            providers: array_map(static fn(ServiceProvider $provider): string => $provider::class, $this->providers),
            durationMs: (microtime(true) - $started) * 1_000.0,
        );
        $this->container->instance(BootReport::class, $report);

        return $report;
    }

    /**
     * A path inside the base path: `$application->path('storage/cache')`.
     *
     * @throws ConfigurationException 9304 for an absolute path or one with a ".." segment
     */
    public function path(string $relative = ''): string
    {
        if ($relative === '') {
            return $this->basePath;
        }

        if (!self::staysInside($relative)) {
            throw InvalidPathException::outsideBase();
        }

        return $this->basePath . DIRECTORY_SEPARATOR . $relative;
    }

    // ── Boot phases ──────────────────────────────────────────────────────

    private function registerAll(): void
    {
        $registration = new RegistrationContainer($this->container);

        foreach ($this->providers as $provider) {
            try {
                $provider->register($registration);
            } catch (\Throwable $error) {
                throw RegistrationFailedException::inProvider($provider::class, $error);
            }
        }

        $registration->close();
    }

    private function bootAll(): void
    {
        foreach ($this->providers as $provider) {
            try {
                $provider->boot();
            } catch (\Throwable $error) {
                throw BootFailedException::inProvider($provider::class, $error);
            }
        }
    }

    // ── Checks ───────────────────────────────────────────────────────────

    private static function directory(string $path): string
    {
        $absolute = preg_match('#\A(?:/|[A-Za-z]:[/\\\\]|\\\\\\\\)#', $path) === 1;
        $real = $absolute && !str_contains($path, "\0") ? realpath($path) : false;

        if ($real === false || !is_dir($real) || !is_readable($real)) {
            throw InvalidBasePathException::notAReadableDirectory();
        }

        return $real;
    }

    /**
     * @param array<mixed> $providers
     *
     * @return list<ServiceProvider>
     */
    private static function providers(array $providers): array
    {
        $listed = [];

        foreach (array_values($providers) as $position => $provider) {
            if (!$provider instanceof ServiceProvider) {
                throw NotAProviderException::atPosition($position + 1, get_debug_type($provider));
            }

            if (isset($listed[$provider::class])) {
                throw DuplicateProviderException::listedTwice($provider::class);
            }

            $listed[$provider::class] = $provider;
        }

        return array_values($listed);
    }

    private static function staysInside(string $relative): bool
    {
        if (str_contains($relative, "\0") || preg_match('#\A(?:[/\\\\]|[A-Za-z]:)#', $relative) === 1) {
            return false;
        }

        $segments = preg_split('#[/\\\\]+#', $relative);

        return $segments !== false && !in_array(needle: '..', haystack: $segments, strict: true);
    }
}
