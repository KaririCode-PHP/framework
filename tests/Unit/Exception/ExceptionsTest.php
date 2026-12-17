<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Exception;

use Closure;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\FrameworkException;
use KaririCode\Framework\Exception\ProviderException;
use KaririCode\Framework\Core\State\PayloadState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationException::class)]
#[CoversClass(ProviderException::class)]
#[CoversClass(FlowConfigurationException::class)]
#[CoversClass(FlowException::class)]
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
        yield 'metadata' => [
            static fn(): FrameworkException => FlowConfigurationException::invalidMetadata('user'),
            FrameworkCode::InvalidMetadata, Configuration::class,
            'The metadata entry "user" needs a non-empty string key and a scalar or null value.',
        ];
        yield 'a retention bound' => [
            static fn(): FrameworkException => FlowConfigurationException::invalidRetention(),
            FrameworkCode::InvalidRetention, Configuration::class,
            'A bounded retention policy keeps at least one transition.',
        ];
        yield 'data with no hash' => [
            static fn(): FrameworkException => FlowException::unhashableData(new \LogicException('x')),
            FrameworkCode::UnhashableData, Runtime::class,
            'The data of a state must serialize for its SHA-256 hash (ARFA 1.3 invariant I4); keep closures and resources out of it.',
        ];
        yield 'a stage name' => [
            static fn(): FrameworkException => FlowConfigurationException::invalidStageName(),
            FrameworkCode::InvalidStageName, Configuration::class,
            'A stage name is 1 to 64 lowercase letters, digits, ".", "_" or "-", and starts with a letter or a digit.',
        ];
        yield 'a stage listed twice' => [
            static fn(): FrameworkException => FlowConfigurationException::duplicateStage('total'),
            FrameworkCode::DuplicateStage, Configuration::class,
            'The stage "total" is listed twice; each stage runs once per pipeline run.',
        ];
        yield 'a handler for the wrong strategy' => [
            static fn(): FrameworkException => FlowConfigurationException::errorHandlerMismatch(),
            FrameworkCode::ErrorHandlerMismatch, Configuration::class,
            'The Custom error strategy needs a handler, and the FailFast and Accumulate strategies take none.',
        ];
        yield 'a stage that failed' => [
            static fn(): FrameworkException => FlowException::stageFailed(stage: 'payment', state: PayloadState::create(data: 1), previous: new \RuntimeException('x')),
            FrameworkCode::StageFailed, Runtime::class,
            'The stage "payment" failed and the pipeline halted; the error is the last one of the state.',
        ];
        yield 'a stage that returned no state' => [
            static fn(): FrameworkException => FlowException::notAState('audit', 'null'),
            FrameworkCode::NotAState, Runtime::class,
            'The stage "audit" returned null, not a KaririCode\Framework\Core\State\PayloadState.',
        ];
        yield 'a stage the pipeline does not have' => [
            static fn(): FrameworkException => FlowConfigurationException::unknownStage('totl'),
            FrameworkCode::UnknownStage, Configuration::class,
            'The pipeline has no stage "totl" to skip.',
        ];
        yield 'a validation of the wrong kind' => [
            static fn(): FrameworkException => FlowException::notAPreparationError('bool'),
            FrameworkCode::NotAPreparationError, Runtime::class,
            'The validation phase returns a list of KaririCode\Framework\Core\Preparation\PreparationError or a KaririCode\Contract\Result\ValidationResult, not bool.',
        ];
        yield 'a malformed rule' => [
            static fn(): FrameworkException => FlowConfigurationException::invalidRule(),
            FrameworkCode::InvalidRule, Configuration::class,
            'A threshold rule names a metric of ARFA 1.3 §9.2 that a pipeline run reports, and a finite threshold.',
        ];
        yield 'too many rules' => [
            static fn(): FrameworkException => FlowConfigurationException::tooManyRules(32),
            FrameworkCode::TooManyRules, Configuration::class,
            'Adaptive control evaluates at most 32 rules after each run, so its cost per run stays bounded.',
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
            FlowException::unhashableData($cause),
            FlowException::stageFailed(stage: 'payment', state: PayloadState::create(data: 1), previous: $cause),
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
