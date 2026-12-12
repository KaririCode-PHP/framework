<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Preparation;

use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Preparation\Preparation;
use KaririCode\Framework\Preparation\PreparationError;
use KaririCode\Framework\Preparation\PreparationResult;
use KaririCode\Framework\Tests\Support\SignUp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Preparation::class)]
#[CoversClass(PreparationResult::class)]
#[CoversClass(PreparationError::class)]
final class PreparationTest extends TestCase
{
    /** @var \ArrayObject<int, string> */
    private \ArrayObject $phases;

    #[\Override]
    protected function setUp(): void
    {
        $this->phases = new \ArrayObject();
    }

    // ── Prepared ─────────────────────────────────────────────────────────

    #[Test]
    public function aValidInputIsSanitizedValidatedTransformedAndConstructedInThatOrder(): void
    {
        $result = $this->preparation()->prepare(['email' => '  ANA@EXAMPLE.COM ', 'name' => ' ana ']);

        self::assertTrue($result->isValid());
        self::assertSame([], $result->errors);
        self::assertInstanceOf(SignUp::class, $result->value);
        self::assertSame('ana@example.com', $result->value->email);
        self::assertSame('Ana', $result->value->name);
        self::assertSame(['sanitize', 'validate', 'transform', 'construct'], $this->phases->getArrayCopy());
    }

    #[Test]
    public function validationSeesTheSanitizedInput(): void
    {
        $result = $this->preparation()->prepare(['email' => " ana@example.com\t", 'name' => 'ana']);

        self::assertTrue($result->isValid());
    }

    // ── Rejected ─────────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function anInvalidInputIsRejectedWithEveryErrorAndNeverTransformedOrConstructed(): void
    {
        $result = $this->preparation()->prepare(['email' => 'not-an-email', 'name' => '']);

        self::assertFalse($result->isValid());
        self::assertNull($result->value);
        self::assertSame(['email', 'name'], array_map(static fn(PreparationError $error): string => $error->field, $result->errors));
        self::assertSame(['email', 'required'], array_map(static fn(PreparationError $error): string => $error->code, $result->errors));
        self::assertSame('The email must be a valid email address.', $result->errors[0]->message);
        self::assertSame(['sanitize', 'validate'], $this->phases->getArrayCopy());
    }

    #[Test]
    public function errorsKeyedByFieldAreTakenInOrder(): void
    {
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => $raw,
            validate: static fn(mixed $clean): array => ['email' => new PreparationError(field: 'email', code: 'email', message: 'Invalid.')],
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): mixed => $ready,
        );

        self::assertSame(['email'], array_map(static fn(PreparationError $error): string => $error->field, $preparation->prepare([])->errors));
    }

    /** @param \Closure(mixed): mixed $validate */
    #[Test]
    #[DataProvider('validationsOfTheWrongKind')]
    #[Group('fail-closed')]
    public function aValidationPhaseThatReturnsAnythingButErrorsIsRefused(\Closure $validate, string $message): void
    {
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => $raw,
            validate: $validate,
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): mixed => $ready,
        );

        try {
            $preparation->prepare([]);
            self::fail('The validation result was accepted.');
        } catch (FlowException $error) {
            self::assertSame(FrameworkCode::NotAPreparationError, $error->errorCode);
            self::assertSame('[FW_9350] The validation phase returns a list of KaririCode\Framework\Preparation\PreparationError, not ' . $message . '.', $error->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(mixed): mixed, string}> */
    public static function validationsOfTheWrongKind(): iterable
    {
        yield 'a boolean' => [static fn(mixed $clean): bool => true, 'bool'];
        yield 'null' => [static fn(mixed $clean): mixed => null, 'null'];
        yield 'a message' => [static fn(mixed $clean): array => [new PreparationError(field: 'a', code: 'b', message: 'c'), 'email is invalid'], 'a list holding string at #2'];
        yield 'a message under a field' => [static fn(mixed $clean): array => ['email' => 'is invalid'], 'a list holding string at #1'];
    }

    // ── Results ──────────────────────────────────────────────────────────

    #[Test]
    public function resultsAreBuiltByTheirNamedConstructors(): void
    {
        $error = new PreparationError(field: 'email', code: 'required', message: 'The email is required.');

        self::assertSame([null, [$error], false], [PreparationResult::rejected([$error])->value, PreparationResult::rejected([$error])->errors, PreparationResult::rejected([$error])->isValid()]);
        self::assertSame(['x', [], true], [PreparationResult::prepared('x')->value, PreparationResult::prepared('x')->errors, PreparationResult::prepared('x')->isValid()]);
        self::assertSame(['email', 'required', 'The email is required.'], [$error->field, $error->code, $error->message]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function preparation(): Preparation
    {
        $phases = $this->phases;

        return new Preparation(
            sanitize: static function (mixed $raw) use ($phases): mixed {
                $phases->append('sanitize');

                return is_array($raw) ? array_map(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value, $raw) : $raw;
            },
            validate: static function (mixed $clean) use ($phases): array {
                $phases->append('validate');
                $fields = is_array($clean) ? $clean : [];
                $errors = [];

                if (!is_string($fields['email'] ?? null) || preg_match('/\A[^@\s]+@[^@\s]+\z/', $fields['email']) !== 1) {
                    $errors[] = new PreparationError(field: 'email', code: 'email', message: 'The email must be a valid email address.');
                }

                if (($fields['name'] ?? '') === '') {
                    $errors[] = new PreparationError(field: 'name', code: 'required', message: 'The name is required.');
                }

                return $errors;
            },
            transform: static function (mixed $clean) use ($phases): array {
                $phases->append('transform');

                return ['email' => strtolower(self::field($clean, 'email')), 'name' => ucfirst(self::field($clean, 'name'))];
            },
            construct: static function (mixed $ready) use ($phases): SignUp {
                $phases->append('construct');

                return new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name'));
            },
        );
    }

    private static function field(mixed $fields, string $name): string
    {
        $value = is_array($fields) ? $fields[$name] ?? '' : '';

        return is_string($value) ? $value : '';
    }
}
