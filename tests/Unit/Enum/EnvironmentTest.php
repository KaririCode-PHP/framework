<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Enum;

use KaririCode\Framework\Enum\Environment;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Tests\Support\ArrayEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Environment::class)]
final class EnvironmentTest extends TestCase
{
    #[Test]
    #[DataProvider('knownValues')]
    public function aKnownValueNamesItsEnvironment(string $value, Environment $expected): void
    {
        self::assertSame($expected, Environment::fromResolver(new ArrayEnvironment(['APP_ENV' => $value])));
    }

    /** @return iterable<string, array{string, Environment}> */
    public static function knownValues(): iterable
    {
        yield 'local' => ['local', Environment::Local];
        yield 'testing' => ['testing', Environment::Testing];
        yield 'staging' => ['staging', Environment::Staging];
        yield 'production' => ['production', Environment::Production];
        yield 'capitals and spaces' => [" Production\n", Environment::Production];
    }

    #[Test]
    public function anUnsetVariableMeansProduction(): void
    {
        self::assertSame(Environment::Production, Environment::fromResolver(new ArrayEnvironment()));
    }

    #[Test]
    public function anotherVariableCanNameTheEnvironment(): void
    {
        $resolver = new ArrayEnvironment(['APP_ENV' => 'production', 'KARIRICODE_ENV' => 'staging']);

        self::assertSame(Environment::Staging, Environment::fromResolver($resolver, 'KARIRICODE_ENV'));
    }

    #[Test]
    #[DataProvider('unknownValues')]
    #[Group('fail-closed')]
    public function anUnknownValueIsRefusedNotTurnedIntoLocal(string $value): void
    {
        try {
            Environment::fromResolver(new ArrayEnvironment(['APP_ENV' => $value]));
            self::fail('The value was accepted.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidEnvironment, $error->errorCode);
            self::assertSame('[FW_9303] The environment variable "APP_ENV" must be local, testing, staging or production.', $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unknownValues(): iterable
    {
        yield 'a short form' => ['prod'];
        yield 'another name' => ['dev'];
        yield 'empty' => [''];
        yield 'blank' => ['  '];
        yield 'a longer word' => ['localhost'];
    }

    #[Test]
    public function onlyLocalAndTestingAreDebugEnvironments(): void
    {
        self::assertTrue(Environment::Local->isDebug());
        self::assertTrue(Environment::Testing->isDebug());
        self::assertFalse(Environment::Staging->isDebug());
        self::assertFalse(Environment::Production->isDebug());
    }
}
