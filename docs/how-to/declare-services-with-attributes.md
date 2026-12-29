# How to declare services with attributes

Let a class say that it is a service, instead of binding it in a provider,
and compile those services for production. The kernel takes no part in it: what
boots is still what the entry script lists
([ADR-004](../adr/ADR-004-attribute-discovery.md)), and one of its lines
creates the container. You need kariricode/dependency-injection 5.2 and
kariricode/class-discovery. An application whose `config/container.php` names
`DiscoveredContainer`, as newer versions of `kcli new` write it, has all of
this already.

## Mark the class

```php
// illustrative: src/Billing/HttpRates.php of an application
use KaririCode\DependencyInjection\Attribute\Singleton;
use Psr\Clock\ClockInterface;

#[Singleton(id: Rates::class)]
final readonly class HttpRates implements Rates
{
    public function __construct(private ClockInterface $clock) {}
}
```

`#[Singleton]` is built once, `#[Scoped]` once per scope and `#[Transient]` on
every request for it. Without an `id`, the service is known by its class.

## Create the container from the classes

In the entry script, replace `new Container()`:

```php
// illustrative: config/container.php of an application
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
use KaririCode\Framework\Core\Application\Application;

$container = new DiscoveredContainer(directories: [$root . '/src'], file: $root . '/var/cache/container.php')->load();

Application::create(basePath: $root, environment: $environment, container: $container, providers: $providers)->boot();
```

`load()` scans the directories, without loading the classes that declare
nothing, and registers what it finds before the providers do. A provider that
binds the same id stops the boot, as two providers would. Providers keep what
needs a value: a host, a connection, a choice by environment.

## Compile on deployment

List `KaririCode\DependencyInjection\Integration\Console\CompileContainerCommand`
with the commands of the application, and run it after installing:

```bash
php bin/console container:compile
```

It writes the file, and `load()` reads it from then on: no scan, and no
reflection of those services. When a service needs something that neither an
attribute nor a provider gives, the command says which one and exits 1, before
any request does.

The file is not compared with the code. Compile on every deployment, and
delete the file in development.
