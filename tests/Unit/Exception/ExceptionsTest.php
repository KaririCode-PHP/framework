<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Exception;

use KaririCode\Exception\Category;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\Exception\Failure;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Exception\BootFailedException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\InputRejectedException;
use KaririCode\Framework\Exception\RegistrationFailedException;
use KaririCode\Framework\Exception\ResolvedWhileRegisteringException;
use KaririCode\Framework\Exception\ServiceUnresolvableException;
use KaririCode\Framework\Exception\StageFailedException;
use KaririCode\Framework\Exception\UnhashableDataException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreparationError::class)]
#[CoversClass(InputRejectedException::class)]
#[CoversClass(RegistrationFailedException::class)]
#[CoversClass(BootFailedException::class)]
#[CoversClass(ServiceUnresolvableException::class)]
#[CoversClass(UnhashableDataException::class)]
#[CoversClass(StageFailedException::class)]
#[CoversClass(ResolvedWhileRegisteringException::class)]
#[CoversClass(FrameworkCode::class)]
final class ExceptionsTest extends TestCase
{
    #[Test]
    public function classificationPreservesThePublicRefusalAndHidesTheProviderCause(): void
    {
        $input = InputRejectedException::byFlow([new PreparationError(field: 'email', code: 'format', message: 'Invalid email.')]);
        $rejected = Failure::of($input);
        self::assertSame($input->clientMessage(), $rejected->message);
        self::assertSame($input->extensions()['reason'], $rejected->code);
        self::assertSame(Category::Validation, $rejected->category);
        self::assertSame('FW_9373', $rejected->code);
        self::assertSame('The input was rejected.', $rejected->message);

        $cause = new \RuntimeException('private-host');
        $error = BootFailedException::inProvider(self::class, $cause);
        $failure = Failure::of($error);
        self::assertSame(Category::ContainerFailure, $failure->category);
        self::assertNull($failure->code);
        self::assertSame($error, $failure->cause);
        self::assertSame($cause, $error->getPrevious());
        self::assertStringNotContainsString('private-host', $failure->message);
    }

    #[Test]
    public function theCauseIsKeptAsThePreviousException(): void
    {
        $cause = new \LogicException('REDIS_PASSWORD is not set');

        foreach ([
            RegistrationFailedException::inProvider('App\P', $cause),
            BootFailedException::inProvider('App\P', $cause),
            ServiceUnresolvableException::requestHandler('router', $cause),
            ServiceUnresolvableException::middleware('cors', $cause),
            UnhashableDataException::forState($cause),
            StageFailedException::halted(stage: 'payment', state: PayloadState::create(data: 1), previous: $cause),
        ] as $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertStringNotContainsString('REDIS_PASSWORD', $error->getMessage());
        }
    }

    #[Test]
    public function identifiersAreQuotedSoControlCharactersCannotForgeALine(): void
    {
        $message = ResolvedWhileRegisteringException::service("cache\n[FW_9300] forged")->getMessage();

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
