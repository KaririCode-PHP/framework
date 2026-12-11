# How to choose the environment

Read the environment the application runs in (local, testing, staging or
production) from `APP_ENV` or another variable, know what an unset or a
mistyped value does, and decide what depends on it with `isDebug()`.

## Read it from a variable

`Environment::fromResolver()` reads one variable through kariricode/contract's
`EnvironmentResolver`, so the kernel never reads `getenv()`, `$_ENV` or
`$_SERVER` itself. kariricode/configurator's `SystemEnvironmentResolver` reads
the process environment, and kariricode/dotenv's store reads a `.env` file; any
object with the interface's two methods works, such as this one over an array:

```php
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Framework\Enum\Environment;

final readonly class ArrayEnvironment implements EnvironmentResolver
{
    /** @param array<string, string> $variables */
    public function __construct(private array $variables) {}

    public function get(string $name): ?string
    {
        return $this->variables[$name] ?? null;
    }

    public function has(string $name): bool
    {
        return isset($this->variables[$name]);
    }
}

assert(Environment::fromResolver(new ArrayEnvironment(['APP_ENV' => 'staging'])) === Environment::Staging);
assert(Environment::fromResolver(new ArrayEnvironment(['APP_ENV' => ' Local '])) === Environment::Local);   // trimmed, any case

// Another variable, for an application that shares a host with others.
assert(Environment::fromResolver(new ArrayEnvironment(['BILLING_ENV' => 'testing']), 'BILLING_ENV') === Environment::Testing);
```

Pass the result to `Application::create()`; the application binds it in the
container under `Environment::class` when it boots.

## Know what an unset or a wrong value does

An unset variable means production. A value that names none of the four
environments is refused at once, with an exception that names the variable and
not the value:

```php
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ConfigurationException;

$resolver = static fn (?string $value): EnvironmentResolver => new class ($value) implements EnvironmentResolver {
    public function __construct(private readonly ?string $value) {}

    public function get(string $name): ?string
    {
        return $this->value;
    }

    public function has(string $name): bool
    {
        return $this->value !== null;
    }
};

assert(Environment::fromResolver($resolver(null)) === Environment::Production);

foreach (['prod', 'dev', ''] as $mistake) {
    try {
        Environment::fromResolver($resolver($mistake));
        assert(false, 'a value that names no environment must be refused');
    } catch (ConfigurationException $exception) {
        assert($exception->getCode() === 9303);
        assert($exception->getMessage() === '[FW_9303] The environment variable "APP_ENV" must be local, testing, staging or production.');
    }
}
```

Both choices fail closed. A server where nobody set the variable runs without
debug output, and a typo such as `prod` stops the deployment instead of
running in whichever environment a guess would pick, possibly one that shows
stack traces to visitors. [Why mistakes stop the boot](../explanation/fail-at-boot.md)
gives the reasoning.

## Decide what depends on it

`isDebug()` tells whether errors may be shown in detail:

| `APP_ENV` | Case | `isDebug()` |
| --- | --- | --- |
| unset | `Environment::Production` | false |
| `production` | `Environment::Production` | false |
| `staging` | `Environment::Staging` | false |
| `testing` | `Environment::Testing` | true |
| `local` | `Environment::Local` | true |

```php
use KaririCode\Framework\Enum\Environment;

assert(Environment::Local->isDebug() === true);
assert(Environment::Staging->isDebug() === false);   // staging mirrors production

$errorDetail = static fn (Environment $environment, Throwable $error): string
    => $environment->isDebug() ? $error::class . ': ' . $error->getMessage() : 'Internal Server Error';

assert($errorDetail(Environment::Production, new RuntimeException('secret path')) === 'Internal Server Error');
```

A provider that needs the environment resolves `Environment::class` from the
container in a factory or in `boot()`; nothing reads a global. In a test, pass
`Environment::Testing` to `Application::create()` directly, as
[Test an application](test-an-application.md) does.

## Related

- [ADR-008](../adr/ADR-008-environment-fails-closed.md): the decision and
  the defect it closed.
- [The Twelve-Factor App, III. Config](https://12factor.net/config): why
  configuration comes from the environment.
- [OWASP ASVS 5.0](https://github.com/OWASP/ASVS/tree/v5.0.0), requirement
  13.4.2: debug modes disabled in production.
