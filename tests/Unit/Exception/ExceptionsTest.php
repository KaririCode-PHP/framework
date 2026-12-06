<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Exception;

use Closure;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\FrameworkException;
use KaririCode\Framework\Exception\ProviderException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationException::class)]
#[CoversClass(ProviderException::class)]
#[CoversClass(FrameworkCode::class)]
final class ExceptionsTest extends TestCase
{
    /**
     * @param Closure(): FrameworkException $build
     * @param class-string                  $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsCodeFamilyAndMessage(Closure $build, FrameworkCode $code, string $family, string $message): void
    {
        $error = $build();

        self::assertSame($code, $error->errorCode);
        self::assertSame($code->value, $error->getCode());
        self::assertInstanceOf($family, $error);
        self::assertSame('[FW_' . $code->value . '] ' . $message, $error->getMessage());
    }

    /** @return iterable<string, array{Closure(): FrameworkException, FrameworkCode, class-string, string}> */
    public static function failures(): iterable
    {
        yield 'a base path' => [
            static fn(): FrameworkException => ConfigurationException::invalidBasePath(),
            FrameworkCode::InvalidBasePath, Configuration::class,
            'The base path must be an absolute path to a readable directory.',
        ];
        yield 'not a provider' => [
            static fn(): FrameworkException => ConfigurationException::notAProvider(3, 'string'),
            FrameworkCode::NotAProvider, Configuration::class,
            'Provider #3 is string, not a KaririCode\Contract\DI\ServiceProvider.',
        ];
        yield 'a provider listed twice' => [
            static fn(): FrameworkException => ConfigurationException::duplicateProvider('App\RouteProvider'),
            FrameworkCode::DuplicateProvider, Configuration::class,
            'The provider "App\\\\RouteProvider" is listed twice; each provider registers and boots once.',
        ];
        yield 'an environment' => [
            static fn(): FrameworkException => ConfigurationException::invalidEnvironment('APP_ENV'),
            FrameworkCode::InvalidEnvironment, Configuration::class,
            'The environment variable "APP_ENV" must be local, testing, staging or production.',
        ];
        yield 'a path' => [
            static fn(): FrameworkException => ConfigurationException::invalidPath(),
            FrameworkCode::InvalidPath, Configuration::class,
            'A path inside the application is relative to the base path and has no ".." segment.',
        ];
        yield 'a second boot' => [
            static fn(): FrameworkException => ConfigurationException::alreadyBooted(),
            FrameworkCode::AlreadyBooted, Configuration::class,
            'The application has already booted on this container, or a boot on it failed; boot again on a new container.',
        ];
        yield 'a look-up while registering' => [
            static fn(): FrameworkException => ConfigurationException::resolvedWhileRegistering('cache'),
            FrameworkCode::ResolvedWhileRegistering, Configuration::class,
            '"cache" was resolved while providers were registering; resolve services in boot() or later.',
        ];
        yield 'a provider that failed to register' => [
            static fn(): FrameworkException => ProviderException::registrationFailed('App\RouteProvider', new \LogicException('x')),
            FrameworkCode::RegistrationFailed, ContainerFailure::class,
            'The provider "App\\\\RouteProvider" failed while registering; no provider was booted.',
        ];
        yield 'a provider that failed to boot' => [
            static fn(): FrameworkException => ProviderException::bootFailed('App\RouteProvider', new \LogicException('x')),
            FrameworkCode::BootFailed, ContainerFailure::class,
            'The provider "App\\\\RouteProvider" failed while booting; the application did not finish booting.',
        ];
        yield 'not a request handler' => [
            static fn(): FrameworkException => ConfigurationException::notARequestHandler('router', 'string'),
            FrameworkCode::NotARequestHandler, Configuration::class,
            'The request handler "router" is string, not a PSR-15 RequestHandlerInterface.',
        ];
        yield 'not a middleware' => [
            static fn(): FrameworkException => ConfigurationException::notAMiddleware('cors', 'stdClass'),
            FrameworkCode::NotAMiddleware, Configuration::class,
            'The middleware "cors" is stdClass, not a PSR-15 MiddlewareInterface.',
        ];
        yield 'a service the container cannot resolve' => [
            static fn(): FrameworkException => ConfigurationException::serviceUnresolvable(role: 'middleware', id: 'cors', previous: new \LogicException('x')),
            FrameworkCode::ServiceUnresolvable, Configuration::class,
            'The middleware "cors" could not be resolved from the container.',
        ];
    }

    #[Test]
    public function theCauseIsKeptAsThePreviousException(): void
    {
        $cause = new \LogicException('REDIS_PASSWORD is not set');

        foreach ([
            ProviderException::registrationFailed('App\P', $cause),
            ProviderException::bootFailed('App\P', $cause),
            ConfigurationException::serviceUnresolvable(role: 'middleware', id: 'cors', previous: $cause),
        ] as $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertStringNotContainsString('REDIS_PASSWORD', $error->getMessage());
        }
    }

    #[Test]
    public function identifiersAreQuotedSoControlCharactersCannotForgeALine(): void
    {
        $message = ConfigurationException::resolvedWhileRegistering("cache\n[FW_9300] forged")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringStartsWith('[FW_9311] "cache\n[FW_9300] forged"', $message);
    }

    #[Test]
    public function theCodesFillTheBlockOfThePackage(): void
    {
        $table = new ErrorCodeTable(FrameworkCode::class);

        self::assertSame('FW', $table->prefix);
        self::assertSame([9300, 9399], [$table->block->first, $table->block->last]);
    }
}
