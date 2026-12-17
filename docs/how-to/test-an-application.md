# How to test an application

Boot the real application in a test, with the same providers as the entry
script, replace the services that reach the outside world with test doubles,
and send it requests in memory, without a web server. Each test boots its own
container, so no state passes from one test to the next.

## Share the list of providers

Keep the providers of the application in one function that the entry script
and the tests both call, so a test boots what production boots:

```php
// illustrative: bootstrap/providers.php of an application
use KaririCode\Contract\DI\ServiceProvider;

/** @return list<ServiceProvider> */
return static fn (array $config): array => [
    new MailServiceProvider(host: $config['mail_host']),
    new OrderServiceProvider(),
];
```

The examples below define the providers in place, so that each one runs on its
own.

## Boot a fresh application for each test

A container boots one application once (a second `boot()` on it throws 9310),
and a test that reused one would see the singletons another test built. Create
the container and the application inside each test:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;

final class Counter
{
    public int $value = 0;
}

final class CounterServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(Counter::class, null, singleton: true);
    }

    public function boot(): void {}
}

$bootApplication = static function (ServiceProvider ...$extra): Application {
    $application = Application::create(
        basePath: __DIR__,
        environment: Environment::Testing,
        container: new Container(),
        providers: [new CounterServiceProvider(), ...$extra],
    );
    $application->boot();

    return $application;
};

$first = $bootApplication();
$first->container->get(Counter::class)->value++;

$second = $bootApplication();

assert($second->container->get(Counter::class)->value === 0);   // nothing leaked from the first
```

`Environment::Testing` lets a provider tell a test run from a real one, and
`isDebug()` is true for it, as for `local`.

## Replace what reaches the outside world

A service that sends mail, charges a card or calls an API should not run in a
test. Add a provider of the test after the application's providers, and give
it the double with `instance()`: it registers after the real binding, and the
application's code receives the double wherever it asks for the service:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;

interface Mailer
{
    public function send(string $to, string $subject): void;
}

final class SmtpMailer implements Mailer
{
    public function send(string $to, string $subject): void
    {
        throw new LogicException('A test must not send mail.');
    }
}

final class RecordingMailer implements Mailer
{
    /** @var list<array{string, string}> */
    public array $sent = [];

    public function send(string $to, string $subject): void
    {
        $this->sent[] = [$to, $subject];
    }
}

final readonly class Welcome
{
    public function __construct(private Mailer $mailer) {}

    public function greet(string $email): void
    {
        $this->mailer->send($email, 'Welcome');
    }
}

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(Mailer::class, SmtpMailer::class, singleton: true);
        $container->bind(Welcome::class, static fn (BindableContainer $services): Welcome => new Welcome($services->get(Mailer::class)), singleton: true);
    }

    public function boot(): void {}
}

/** Puts test doubles in place of the services that reach the outside world. */
final readonly class Doubles implements ServiceProvider
{
    /** @param array<string, object> $services */
    public function __construct(private array $services) {}

    public function register(BindableContainer $container): void
    {
        foreach ($this->services as $id => $double) {
            $container->instance($id, $double);
        }
    }

    public function boot(): void {}
}

$mailer = new RecordingMailer();
$container = new Container();
Application::create(basePath: __DIR__, environment: Environment::Testing, container: $container, providers: [
    new AppServiceProvider(),
    new Doubles([Mailer::class => $mailer]),   // last, so its bindings win
])->boot();

$container->get(Welcome::class)->greet('ana@example.com');

assert($mailer->sent === [['ana@example.com', 'Welcome']]);
```

Replace a service before anything resolves it: a singleton built earlier keeps
the dependency it was built with. Doing it from a provider, during the boot,
guarantees that.

## Send it requests

Build the kernel from the booted container, as the entry script does, and call
`handle()` with requests built in memory. No server, no network:

```php
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class EchoPath implements RequestHandlerInterface
{
    public function __construct(private Application $application) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $body = json_encode(['path' => $request->getUri()->getPath(), 'environment' => $this->application->environment->value], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return new Response(200, '', ['Content-Type' => 'application/json'], \KaririCode\Http\Core\Message\Stream::fromString($body));
    }
}

final class AppServiceProvider implements ServiceProvider
{
    public function register(BindableContainer $container): void
    {
        $container->bind(EchoPath::class, static fn (BindableContainer $services): EchoPath => new EchoPath($services->get(Application::class)), singleton: true);
    }

    public function boot(): void {}
}

$application = Application::create(basePath: __DIR__, environment: Environment::Testing, container: new Container(), providers: [new AppServiceProvider()]);
$application->boot();
$kernel = HttpKernel::fromContainer(container: $application->container, handler: EchoPath::class);

$response = $kernel->handle(new ServerRequest('GET', '/orders/42', ['Accept' => 'application/json']));

assert($response->getStatusCode() === 200);
assert((string) $response->getBody() === '{"path":"/orders/42","environment":"testing"}');
```

The application binds itself under `Application::class` when it boots, so a
service that needs the base path or the environment can ask the container for
it, as `EchoPath` does.

## In a PHPUnit test

Put together, a test case boots in `setUp()` and asserts with PHPUnit's
methods. kcode runs it with the toolchain of the project:

```php
// illustrative: a PHPUnit test, run by kcode test, not as a script
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Http\Core\Message\ServerRequest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WelcomeTest extends TestCase
{
    private RecordingMailer $mailer;
    private HttpKernel $kernel;

    protected function setUp(): void
    {
        $this->mailer = new RecordingMailer();
        $container = new Container();
        Application::create(basePath: dirname(__DIR__), environment: Environment::Testing, container: $container, providers: [
            ...(require dirname(__DIR__) . '/bootstrap/providers.php')(['mail_host' => 'localhost']),
            new Doubles([Mailer::class => $this->mailer]),
        ])->boot();
        $this->kernel = HttpKernel::fromContainer(container: $container, handler: 'router');
    }

    #[Test]
    public function aSignUpSendsTheWelcomeMail(): void
    {
        $response = $this->kernel->handle(new ServerRequest('POST', '/sign-up', [], \KaririCode\Http\Core\Message\Stream::fromString('{"email":"ana@example.com"}')));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame([['ana@example.com', 'Welcome']], $this->mailer->sent);
    }
}
```

## Related

- [Write a service provider](write-a-service-provider.md): what a provider
  may do while it registers.
- [ADR-009](../adr/ADR-009-patterns-and-helpers.md): why the kernel ships no
  test base class.
- `tests/Integration/ApplicationStackTest.php` of this package: the kernel
  tested the way this guide describes.
