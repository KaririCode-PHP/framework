<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Flow;

use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Exception\ValidResultIsNoFailureException;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Tests\Support\SignUpFlow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A result of a flow as kariricode/contract's ValidationResult, and so as the ecosystem's Failure (ADR-023). */
#[CoversClass(FlowResult::class)]
#[CoversClass(PreparationError::class)]
final class FlowResultTest extends TestCase
{
    #[Test]
    public function aRejectedRunIsAnInvalidResultWhoseFailureListsEveryError(): void
    {
        $result = SignUpFlow::build()->run(['email' => 'nope', 'name' => '']);
        $failure = Failure::invalid($result);

        self::assertFalse($result->isValid);
        self::assertSame(Category::Validation, $failure->category);
        self::assertSame(
            [['email', 'email', 'The email must be a <valid> email address.'], ['name', 'required', 'The name is required.']],
            array_map(static fn(object $error): array => [$error->field, $error->code, $error->message], $failure->violations),
        );
    }

    #[Test]
    public function aCompletedRunIsValidAndNoFailure(): void
    {
        $result = SignUpFlow::build()->run(['email' => 'ana@example.com', 'name' => 'ana']);

        self::assertTrue($result->isValid);
        $this->expectException(ValidResultIsNoFailureException::class);
        Failure::invalid($result);
    }
}
