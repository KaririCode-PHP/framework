<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Application;

use KaririCode\Framework\Core\Application\RegistrationContainer;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Tests\Support\ArrayContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegistrationContainer::class)]
final class RegistrationContainerTest extends TestCase
{
    #[Test]
    #[Group('fail-closed')]
    public function nothingIsResolvedWhileTheWindowIsOpen(): void
    {
        $container = new ArrayContainer();
        $container->instance('clock', 'system');
        $registration = new RegistrationContainer($container);

        try {
            $registration->get('clock');
            self::fail('get() resolved while providers register.');
        } catch (ConfigurationException $error) {
            self::assertSame(FrameworkCode::ResolvedWhileRegistering, $error->errorCode);
            self::assertSame('[FW_9311] "clock" was resolved while providers were registering; resolve services in boot() or later.', $error->getMessage());
        }

        self::assertSame(['instance clock'], $container->log);
    }

    #[Test]
    public function bindingAndCheckingGoStraightToTheContainer(): void
    {
        $container = new ArrayContainer();
        $registration = new RegistrationContainer($container);

        $registration->bind('handler', static fn(): string => 'built', singleton: true);
        $registration->bind('factory', static fn(): string => 'fresh');
        $registration->instance('limit', 600);

        self::assertTrue($registration->has('handler'));
        self::assertFalse($registration->has('missing'));
        self::assertSame(
            ['bind handler (singleton)', 'bind factory', 'instance limit', 'has handler', 'has missing'],
            $container->log,
        );
    }

    #[Test]
    public function closingTheWindowLetsEveryLookUpThrough(): void
    {
        $container = new ArrayContainer();
        $registration = new RegistrationContainer($container);
        $registration->instance('limit', 600);

        $registration->close();

        self::assertSame(600, $registration->get('limit'));
        self::assertSame(['instance limit', 'get limit'], $container->log);
    }
}
