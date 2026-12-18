# How to write a service provider

Write a provider that binds its services in `register()` and wires them
together in `boot()`, give it its configuration through its constructor, and
read the errors the kernel raises when a provider breaks the rules. A provider
implements kariricode/contract's `ServiceProvider`, so the same class works for
the kernel and for any other container of the contract;
[the tutorial](../tutorials/first-application.md) shows one in an application.

## Bind in register()

`register()` receives the container and tells it how to build each service. It
binds; it does not build:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;

final class Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}

final readonly class Mailer
{
    public function __construct(public string $host, public Clock $clock) {}
}

final class MailServiceProvider implements ServiceProvider
{
    public function __construct(private readonly string $host) {}

    public function register(BindableContainer $container): void
    {
        $container->bind(Clock::class, null, singleton: true);                 // the container builds the class
        $container->bind(Mailer::class, fn (BindableContainer $services): Mailer
            => new Mailer($this->host, $services->get(Clock::class)), singleton: true);
        $container->instance('mail.host', $this->host);                        // a value, as it is
    }

    public function boot(): void {}
}

$container = new Container();
Application::create(basePath: __DIR__, environment: Environment::Testing, container: $container, providers: [
    new MailServiceProvider(host: 'smtp.example.com'),
])->boot();

$mailer = $container->get(Mailer::class);

assert($mailer->host === 'smtp.example.com');
assert($mailer === $container->get(Mailer::class));                 // singleton: built once
assert($mailer->clock === $container->get(Clock::class));
assert($container->get('mail.host') === 'smtp.example.com');
```

The forms of `bind()`: a factory, which the container calls with itself when
the service is first needed; a class name to build; or `null` to build the
identifier itself. With `singleton: true` the first result is kept.
`instance()` stores a value that is already built.

The configuration comes in through the constructor (`host` above): the kernel
reads no configuration files, and the entry script that lists the providers is
where values from the environment or from kariricode/configurator are passed
in.

## Wire in boot()

`boot()` runs after every provider has registered, so it may resolve any
service, including those of providers listed after it. Keep the container
`register()` received if `boot()` needs it:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;

final class HealthChecks
{
    /** @var array<string, Closure(): bool> */
    public array $checks = [];
}

/** Adds a check to a registry another provider owns. */
final class DatabaseServiceProvider implements ServiceProvider
{
    private BindableContainer $container;

    public function register(BindableContainer $container): void
    {
        $this->container = $container;
    }

    public function boot(): void
    {
        $this->container->get(HealthChecks::class)->checks['database'] = static fn (): bool => true;
    }
}

final class HealthServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(HealthChecks::class, null, singleton: true);
    }

    public function boot(): void {}
}

$container = new Container();
Application::create(basePath: __DIR__, environment: Environment::Testing, container: $container, providers: [
    new DatabaseServiceProvider(),   // listed first, uses a service of the next one
    new HealthServiceProvider(),
])->boot();

assert(array_keys($container->get(HealthChecks::class)->checks) === ['database']);
```

Because every `register()` runs before any `boot()`, the order of the list does
not decide what a provider can use. It decides only the order in which each
phase calls them.

## Read the errors

The kernel stops the boot at the first provider that breaks a rule, with a
coded exception that names the provider and keeps the cause as the previous
exception:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\BootFailedException;
use KaririCode\Framework\Exception\DuplicateProviderException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\RegistrationFailedException;
use KaririCode\Framework\Exception\ResolvedWhileRegisteringException;

final class EagerProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->get('mailer');   // resolving while providers register
    }

    public function boot(): void {}
}

final class FailingProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void {}

    public function boot(): void
    {
        throw new RuntimeException('SMTP host unreachable');
    }
}

$bootWith = static function (ServiceProvider ...$providers): ?Throwable {
    try {
        Application::create(basePath: __DIR__, environment: Environment::Testing, container: new Container(), providers: $providers)->boot();
    } catch (Throwable $exception) {
        return $exception;
    }

    return null;
};

$eager = $bootWith(new EagerProvider());

assert($eager instanceof RegistrationFailedException && $eager->errorCode === FrameworkCode::RegistrationFailed);   // 9312
assert($eager->getPrevious() instanceof ResolvedWhileRegisteringException && $eager->getPrevious()->getCode() === 9311);
assert($eager->getMessage() === '[FW_9312] The provider "EagerProvider" failed while registering; no provider was booted.');

$failing = $bootWith(new FailingProvider());

assert($failing instanceof BootFailedException && $failing->getCode() === 9313);
assert($failing->getPrevious()?->getMessage() === 'SMTP host unreachable');

$twice = $bootWith(new FailingProvider(), new FailingProvider());

assert($twice instanceof DuplicateProviderException && $twice->getCode() === 9302);   // listed twice
```

| Code | When |
| --- | --- |
| 9301 | an entry of the list is not a `ServiceProvider` |
| 9302 | a provider class is listed twice |
| 9311 | a service was resolved inside `register()`; it is the previous exception of 9312 |
| 9312 | a provider threw while registering; no provider was booted |
| 9313 | a provider threw while booting; the application did not finish booting |

The messages name the provider class and never repeat the cause's message,
which may hold a value or a path: log the previous exception to see it. A
container that has started a boot, failed or not, cannot boot again (9310);
retry with a new container.

## Declare it for discovery

A package lists its providers in its composer.json, so an application that
installs it boots them without naming them:

```json
{
    "name": "acme/reports",
    "extra": {
        "kariricode": {
            "providers": ["Acme\\Reports\\ReportServiceProvider"]
        }
    }
}
```

The application reads every declaration through `PackageManifest`, from
Composer's installed.json, with a cache it keeps in a file of its own:

```php
// illustrative: needs an installed application with its vendor directory
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Discovery\PackageManifest;
use KaririCode\Framework\Enum\Environment;

$providers = PackageManifest::cached(__DIR__, __DIR__ . '/var/cache/packages.json')
    ->providers(new ConnectionServiceProvider(dsn: $dsn));   // takes the place of the declared class
Application::create(basePath: __DIR__, environment: Environment::Production, container: new Container(), providers: $providers)->boot();
```

Declare only providers the application can build with no argument, or
document the configuration a provider needs: the application builds that
one itself and passes it to `providers()`, where it replaces the declared
class. A declared provider nobody passes and that needs arguments stops the
boot with 9306, as does a class that does not exist or is no
`ServiceProvider`. An application keeps a package out with
`"dont-discover": ["acme/reports"]` under `extra.kariricode` of its own
composer.json. A package's providers boot after those of the packages it
requires ([ADR-021](../adr/ADR-021-the-ecosystem-integration.md)).

## Defer a provider until its service is used

Every provider the kernel is given registers and boots during `boot()`. A
provider whose services are costly to set up and rarely used can wait for its
first use instead: implement kariricode/dependency-injection's
`DeferredProvider` and add it to that container, not to the kernel's list:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Provider\DeferredProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;

final readonly class ReportRenderer
{
    public function __construct(public string $fontPath) {}
}

final class ReportServiceProvider implements DeferredProvider
{
    public static int $registrations = 0;

    public function provides(): array
    {
        return [ReportRenderer::class];
    }

    public function register(BindableContainer $container): void
    {
        self::$registrations++;
        $container->bind(ReportRenderer::class, static fn (): ReportRenderer => new ReportRenderer('/usr/share/fonts'), singleton: true);
    }

    public function boot(): void {}
}

$container = new Container();
$container->addProvider(new ReportServiceProvider());
Application::create(basePath: __DIR__, environment: Environment::Testing, container: $container)->boot();

assert(ReportServiceProvider::$registrations === 0);   // not yet

$renderer = $container->get(ReportRenderer::class);

assert(ReportServiceProvider::$registrations === 1);   // on first use
assert($renderer->fontPath === '/usr/share/fonts');
```

`provides()` lists every identifier the provider binds. Deferral is the
container's feature, so the kernel keeps no list of its own
([ADR-002](../adr/ADR-002-deferred-providers.md)).

## Related

- [Why the boot has two phases](../explanation/two-phase-boot.md): the reason
  for the rules above.
- [ADR-001](../adr/ADR-001-two-phase-boot.md) and
  [ADR-012](../adr/ADR-012-coded-exceptions.md): the boot and the codes.
- kariricode/contract's `ServiceProvider` and `BindableContainer`, the
  interfaces every provider and container of the ecosystem implement.
