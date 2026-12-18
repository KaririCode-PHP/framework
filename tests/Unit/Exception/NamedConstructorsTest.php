<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\AlreadyBootedException;
use KaririCode\Framework\Exception\BootFailedException;
use KaririCode\Framework\Exception\DuplicateMiddlewareException;
use KaririCode\Framework\Exception\DuplicateProviderException;
use KaririCode\Framework\Exception\DuplicateStageException;
use KaririCode\Framework\Exception\ErrorHandlerMismatchException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\FrameworkException;
use KaririCode\Framework\Exception\InvalidBasePathException;
use KaririCode\Framework\Exception\InvalidEnvironmentException;
use KaririCode\Framework\Exception\InvalidMetadataException;
use KaririCode\Framework\Exception\InvalidPathException;
use KaririCode\Framework\Exception\InvalidRetentionException;
use KaririCode\Framework\Exception\InvalidRuleException;
use KaririCode\Framework\Exception\InvalidStageNameException;
use KaririCode\Framework\Exception\ManifestUnreadableException;
use KaririCode\Framework\Exception\ManifestUnwritableException;
use KaririCode\Framework\Exception\NotAMiddlewareException;
use KaririCode\Framework\Exception\NotAPreparationErrorException;
use KaririCode\Framework\Exception\NotAProviderException;
use KaririCode\Framework\Exception\NotARequestHandlerException;
use KaririCode\Framework\Exception\NotAStateException;
use KaririCode\Framework\Exception\RegistrationFailedException;
use KaririCode\Framework\Exception\ResolvedWhileRegisteringException;
use KaririCode\Framework\Exception\ServiceUnresolvableException;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Exception\TooManyRulesException;
use KaririCode\Framework\Exception\UndiscoverableProviderException;
use KaririCode\Framework\Exception\UnhashableDataException;
use KaririCode\Framework\Exception\UnknownStageException;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-019). A message states the rule and repeats no value it was given
 * (E-047).
 */
#[CoversClass(InvalidBasePathException::class)]
#[CoversClass(NotAProviderException::class)]
#[CoversClass(DuplicateProviderException::class)]
#[CoversClass(InvalidEnvironmentException::class)]
#[CoversClass(InvalidPathException::class)]
#[CoversClass(AlreadyBootedException::class)]
#[CoversClass(ResolvedWhileRegisteringException::class)]
#[CoversClass(RegistrationFailedException::class)]
#[CoversClass(BootFailedException::class)]
#[CoversClass(NotARequestHandlerException::class)]
#[CoversClass(NotAMiddlewareException::class)]
#[CoversClass(ServiceUnresolvableException::class)]
#[CoversClass(InvalidMetadataException::class)]
#[CoversClass(InvalidRetentionException::class)]
#[CoversClass(UnhashableDataException::class)]
#[CoversClass(InvalidStageNameException::class)]
#[CoversClass(DuplicateStageException::class)]
#[CoversClass(ErrorHandlerMismatchException::class)]
#[CoversClass(StageFailedException::class)]
#[CoversClass(NotAStateException::class)]
#[CoversClass(UnknownStageException::class)]
#[CoversClass(NotAPreparationErrorException::class)]
#[CoversClass(InvalidRuleException::class)]
#[CoversClass(TooManyRulesException::class)]
#[CoversClass(ManifestUnreadableException::class)]
#[CoversClass(UndiscoverableProviderException::class)]
#[CoversClass(ManifestUnwritableException::class)]
#[CoversClass(DuplicateMiddlewareException::class)]
#[CoversClass(FrameworkCode::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): FrameworkException, FrameworkCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'InvalidBasePathException::notAReadableDirectory' => [static fn(): FrameworkException => InvalidBasePathException::notAReadableDirectory(), FrameworkCode::InvalidBasePath, Configuration::class, '[FW_9300] The base path must be an absolute path to a readable directory.', []];
        yield 'NotAProviderException::atPosition' => [static fn(): FrameworkException => NotAProviderException::atPosition(position: 2, type: 'stdClass'), FrameworkCode::NotAProvider, Configuration::class, '[FW_9301] Provider #2 is stdClass, not a KaririCode\\Contract\\DI\\ServiceProvider.', ['position' => 2, 'type' => 'stdClass']];
        yield 'DuplicateProviderException::listedTwice' => [static fn(): FrameworkException => DuplicateProviderException::listedTwice(provider: 'Acme\\Cache\\CacheProvider'), FrameworkCode::DuplicateProvider, Configuration::class, '[FW_9302] The provider "Acme\\\\Cache\\\\CacheProvider" is listed twice; each provider registers and boots once.', ['provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'InvalidEnvironmentException::fromVariable' => [static fn(): FrameworkException => InvalidEnvironmentException::fromVariable(variable: 'APP_ENV'), FrameworkCode::InvalidEnvironment, Configuration::class, '[FW_9303] The environment variable "APP_ENV" must be local, testing, staging or production.', ['variable' => 'APP_ENV']];
        yield 'InvalidPathException::outsideBase' => [static fn(): FrameworkException => InvalidPathException::outsideBase(), FrameworkCode::InvalidPath, Configuration::class, '[FW_9304] A path inside the application is relative to the base path and has no ".." segment.', []];
        yield 'AlreadyBootedException::onThisContainer' => [static fn(): FrameworkException => AlreadyBootedException::onThisContainer(), FrameworkCode::AlreadyBooted, Configuration::class, '[FW_9310] The application has already booted on this container, or a boot on it failed; boot again on a new container.', []];
        yield 'ResolvedWhileRegisteringException::service' => [static fn(): FrameworkException => ResolvedWhileRegisteringException::service(id: 'router'), FrameworkCode::ResolvedWhileRegistering, Configuration::class, '[FW_9311] "router" was resolved while providers were registering; resolve services in boot() or later.', ['id' => 'router']];
        yield 'RegistrationFailedException::inProvider' => [static fn(): FrameworkException => RegistrationFailedException::inProvider(provider: 'Acme\\Cache\\CacheProvider', previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::RegistrationFailed, ContainerFailure::class, '[FW_9312] The provider "Acme\\\\Cache\\\\CacheProvider" failed while registering; no provider was booted.', ['provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'BootFailedException::inProvider' => [static fn(): FrameworkException => BootFailedException::inProvider(provider: 'Acme\\Cache\\CacheProvider', previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::BootFailed, ContainerFailure::class, '[FW_9313] The provider "Acme\\\\Cache\\\\CacheProvider" failed while booting; the application did not finish booting.', ['provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'NotARequestHandlerException::resolvedTo' => [static fn(): FrameworkException => NotARequestHandlerException::resolvedTo(id: 'router', type: 'stdClass'), FrameworkCode::NotARequestHandler, Configuration::class, '[FW_9320] The request handler "router" is stdClass, not a PSR-15 RequestHandlerInterface.', ['id' => 'router', 'type' => 'stdClass']];
        yield 'NotAMiddlewareException::resolvedTo' => [static fn(): FrameworkException => NotAMiddlewareException::resolvedTo(id: 'router', type: 'stdClass'), FrameworkCode::NotAMiddleware, Configuration::class, '[FW_9321] The middleware "router" is stdClass, not a PSR-15 MiddlewareInterface.', ['id' => 'router', 'type' => 'stdClass']];
        yield 'ServiceUnresolvableException::requestHandler' => [static fn(): FrameworkException => ServiceUnresolvableException::requestHandler(id: 'router', previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::ServiceUnresolvable, Configuration::class, '[FW_9322] The request handler "router" could not be resolved from the container.', ['id' => 'router']];
        yield 'ServiceUnresolvableException::middleware' => [static fn(): FrameworkException => ServiceUnresolvableException::middleware(id: 'router', previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::ServiceUnresolvable, Configuration::class, '[FW_9322] The middleware "router" could not be resolved from the container.', ['id' => 'router']];
        yield 'InvalidMetadataException::entry' => [static fn(): FrameworkException => InvalidMetadataException::entry(entry: '#0'), FrameworkCode::InvalidMetadata, Configuration::class, '[FW_9330] The metadata entry "#0" needs a non-empty string key and a scalar or null value.', ['entry' => '#0']];
        yield 'InvalidRetentionException::belowOne' => [static fn(): FrameworkException => InvalidRetentionException::belowOne(), FrameworkCode::InvalidRetention, Configuration::class, '[FW_9331] A bounded retention policy keeps at least one transition.', []];
        yield 'UnhashableDataException::forState' => [static fn(): FrameworkException => UnhashableDataException::forState(previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::UnhashableData, Configuration::class, '[FW_9332] The data of a state must serialize for its SHA-256 hash (ARFA 1.3 invariant I4); keep closures and resources out of it.', []];
        yield 'InvalidStageNameException::malformed' => [static fn(): FrameworkException => InvalidStageNameException::malformed(), FrameworkCode::InvalidStageName, Configuration::class, '[FW_9340] A stage name is 1 to 64 lowercase letters, digits, ".", "_" or "-", and starts with a letter or a digit.', []];
        yield 'DuplicateStageException::listedTwice' => [static fn(): FrameworkException => DuplicateStageException::listedTwice(stage: 'payment'), FrameworkCode::DuplicateStage, Configuration::class, '[FW_9341] The stage "payment" is listed twice; each stage runs once per pipeline run.', ['stage' => 'payment']];
        yield 'ErrorHandlerMismatchException::customWithoutHandler' => [static fn(): FrameworkException => ErrorHandlerMismatchException::customWithoutHandler(), FrameworkCode::ErrorHandlerMismatch, Configuration::class, '[FW_9342] The Custom error strategy needs a handler.', []];
        yield 'ErrorHandlerMismatchException::handlerWithoutCustom' => [static fn(): FrameworkException => ErrorHandlerMismatchException::handlerWithoutCustom(), FrameworkCode::ErrorHandlerMismatch, Configuration::class, '[FW_9342] The FailFast and Accumulate strategies take no handler; the Custom strategy takes one.', []];
        yield 'StageFailedException::halted' => [static fn(): FrameworkException => StageFailedException::halted(stage: 'payment', state: PayloadState::create(data: 1), previous: new LogicException('REDIS_PASSWORD is not set')), FrameworkCode::StageFailed, Runtime::class, '[FW_9343] The stage "payment" failed and the pipeline halted; the error is the last one of the state.', ['stage' => 'payment']];
        yield 'NotAStateException::returnedBy' => [static fn(): FrameworkException => NotAStateException::returnedBy(stage: 'payment', type: 'stdClass'), FrameworkCode::NotAState, Configuration::class, '[FW_9344] The stage "payment" returned stdClass, not a KaririCode\\Framework\\Core\\State\\PayloadState.', ['stage' => 'payment', 'type' => 'stdClass']];
        yield 'UnknownStageException::toSkip' => [static fn(): FrameworkException => UnknownStageException::toSkip(stage: 'payment'), FrameworkCode::UnknownStage, Configuration::class, '[FW_9345] The pipeline has no stage "payment" to skip.', ['stage' => 'payment']];
        yield 'NotAPreparationErrorException::returned' => [static fn(): FrameworkException => NotAPreparationErrorException::returned(type: 'stdClass'), FrameworkCode::NotAPreparationError, Configuration::class, '[FW_9350] The validation phase returns a list of KaririCode\\Framework\\Core\\Preparation\\PreparationError or a KaririCode\\Contract\\Result\\ValidationResult, not stdClass.', ['type' => 'stdClass']];
        yield 'NotAPreparationErrorException::listHolding' => [static fn(): FrameworkException => NotAPreparationErrorException::listHolding(type: 'stdClass', position: 2), FrameworkCode::NotAPreparationError, Configuration::class, '[FW_9350] The validation phase returned a list holding stdClass at #2; each entry is a KaririCode\\Framework\\Core\\Preparation\\PreparationError.', ['type' => 'stdClass', 'position' => 2]];
        yield 'NotAPreparationErrorException::invalidWithoutErrors' => [static fn(): FrameworkException => NotAPreparationErrorException::invalidWithoutErrors(), FrameworkCode::NotAPreparationError, Configuration::class, '[FW_9350] The validation phase returned a ValidationResult that is invalid and lists no error.', []];
        yield 'InvalidRuleException::unknownMetric' => [static fn(): FrameworkException => InvalidRuleException::unknownMetric(), FrameworkCode::InvalidRule, Configuration::class, '[FW_9360] A threshold rule names a metric of ARFA 1.3 §9.2 that a pipeline run reports.', []];
        yield 'InvalidRuleException::notFinite' => [static fn(): FrameworkException => InvalidRuleException::notFinite(), FrameworkCode::InvalidRule, Configuration::class, '[FW_9360] A threshold rule has a finite threshold.', []];
        yield 'InvalidRuleException::notAThresholdRule' => [static fn(): FrameworkException => InvalidRuleException::notAThresholdRule(type: 'stdClass'), FrameworkCode::InvalidRule, Configuration::class, '[FW_9360] Adaptive control takes ThresholdRule entries, not stdClass.', ['type' => 'stdClass']];
        yield 'TooManyRulesException::above' => [static fn(): FrameworkException => TooManyRulesException::above(limit: 32), FrameworkCode::TooManyRules, Configuration::class, '[FW_9361] Adaptive control evaluates at most 32 rules after each run, so its cost per run stays bounded.', ['limit' => 32]];
        yield 'ManifestUnreadableException::installedMissing' => [static fn(): FrameworkException => ManifestUnreadableException::installedMissing(composerFile: '/srv/app/composer.json'), FrameworkCode::ManifestUnreadable, Configuration::class, '[FW_9305] Composer\'s installed.json is missing: install the dependencies with Composer first.', ['composerFile' => '/srv/app/composer.json']];
        yield 'ManifestUnreadableException::rootMissing' => [static fn(): FrameworkException => ManifestUnreadableException::rootMissing(composerFile: '/srv/app/composer.json'), FrameworkCode::ManifestUnreadable, Configuration::class, '[FW_9305] The application has no composer.json at its base path.', ['composerFile' => '/srv/app/composer.json']];
        yield 'ManifestUnreadableException::unreadable' => [static fn(): FrameworkException => ManifestUnreadableException::unreadable(composerFile: '/srv/app/composer.json'), FrameworkCode::ManifestUnreadable, Configuration::class, '[FW_9305] A Composer file the package manifest reads cannot be read: give the process read access to it.', ['composerFile' => '/srv/app/composer.json']];
        yield 'ManifestUnreadableException::notJson' => [static fn(): FrameworkException => ManifestUnreadableException::notJson(composerFile: '/srv/app/composer.json'), FrameworkCode::ManifestUnreadable, Configuration::class, '[FW_9305] A Composer file the package manifest reads is not valid JSON.', ['composerFile' => '/srv/app/composer.json']];
        yield 'ManifestUnreadableException::malformed' => [static fn(): FrameworkException => ManifestUnreadableException::malformed(composerFile: '/srv/app/composer.json'), FrameworkCode::ManifestUnreadable, Configuration::class, '[FW_9305] A Composer file the package manifest reads does not have the layout Composer writes.', ['composerFile' => '/srv/app/composer.json']];
        yield 'UndiscoverableProviderException::classMissing' => [static fn(): FrameworkException => UndiscoverableProviderException::classMissing(package: 'acme/cache', provider: 'Acme\\Cache\\CacheProvider'), FrameworkCode::UndiscoverableProvider, Configuration::class, '[FW_9306] The package "acme/cache" declares the provider "Acme\\\\Cache\\\\CacheProvider", which does not exist.', ['package' => 'acme/cache', 'provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'UndiscoverableProviderException::notAProvider' => [static fn(): FrameworkException => UndiscoverableProviderException::notAProvider(package: 'acme/cache', provider: 'Acme\\Cache\\CacheProvider'), FrameworkCode::UndiscoverableProvider, Configuration::class, '[FW_9306] The package "acme/cache" declares "Acme\\\\Cache\\\\CacheProvider", which is not a kariricode/contract ServiceProvider.', ['package' => 'acme/cache', 'provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'UndiscoverableProviderException::unconfigured' => [static fn(): FrameworkException => UndiscoverableProviderException::unconfigured(package: 'acme/cache', provider: 'Acme\\Cache\\CacheProvider'), FrameworkCode::UndiscoverableProvider, Configuration::class, '[FW_9306] The package "acme/cache" declares the provider "Acme\\\\Cache\\\\CacheProvider", whose constructor needs arguments: build it in the application with its configuration, or keep the package out of discovery.', ['package' => 'acme/cache', 'provider' => 'Acme\\Cache\\CacheProvider']];
        yield 'UndiscoverableProviderException::notAClassName' => [static fn(): FrameworkException => UndiscoverableProviderException::notAClassName(package: 'acme/cache'), FrameworkCode::UndiscoverableProvider, Configuration::class, '[FW_9306] The package "acme/cache" declares a provider that is not a class name.', ['package' => 'acme/cache']];
        yield 'ManifestUnwritableException::atPath' => [static fn(): FrameworkException => ManifestUnwritableException::atPath(cacheFile: '/srv/app/var/packages.json'), FrameworkCode::ManifestUnwritable, Configuration::class, '[FW_9307] The package manifest cache cannot be written: give the process write access to its directory, or build the cache at deploy.', ['cacheFile' => '/srv/app/var/packages.json']];
        yield 'DuplicateMiddlewareException::inStack' => [static fn(): FrameworkException => DuplicateMiddlewareException::inStack(id: 'router'), FrameworkCode::DuplicateMiddleware, Configuration::class, '[FW_9323] The middleware "router" is listed twice in the stack.', ['id' => 'router']];
    }

    /**
     * @param \Closure(): FrameworkException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, FrameworkCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }
}
