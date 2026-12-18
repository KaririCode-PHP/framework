<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\Preparation;

use KaririCode\Contract\Result\SanitizationResult;
use KaririCode\Contract\Result\TransformationResult;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Contract\Sanitizer\Sanitizer;
use KaririCode\Contract\Transformer\Transformer;
use KaririCode\Contract\Validator\Validator;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\Preparation\PreparationResult;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\NotAPreparationErrorException;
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
        } catch (NotAPreparationErrorException $error) {
            self::assertSame(FrameworkCode::NotAPreparationError, $error->errorCode);
            self::assertSame($message, $error->getMessage());
        }
    }

    /** @return iterable<string, array{\Closure(mixed): mixed, string}> */
    public static function validationsOfTheWrongKind(): iterable
    {
        $returns = '[FW_9350] The validation phase returns a list of KaririCode\Framework\Core\Preparation\PreparationError or a KaririCode\Contract\Result\ValidationResult, not ';
        $holds = static fn(int $position): string => '[FW_9350] The validation phase returned a list holding string at #' . $position . '; each entry is a KaririCode\Framework\Core\Preparation\PreparationError.';

        yield 'a boolean' => [static fn(mixed $clean): bool => true, $returns . 'bool.'];
        yield 'null' => [static fn(mixed $clean): mixed => null, $returns . 'null.'];
        yield 'a message' => [static fn(mixed $clean): array => [new PreparationError(field: 'a', code: 'b', message: 'c'), 'email is invalid'], $holds(2)];
        yield 'a message under a field' => [static fn(mixed $clean): array => ['email' => 'is invalid'], $holds(1)];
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

    // ── Component results (kariricode/contract 2.13) ─────────────────────

    #[Test]
    public function theResultsOfTheComponentEnginesAreUnwrapped(): void
    {
        /** @var \ArrayObject<int, mixed> $validated */
        $validated = new \ArrayObject();
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): SanitizationResult => new readonly class (['email' => 'ana@example.com', 'name' => 'ana']) implements SanitizationResult {
                /** @param array<array-key, mixed> $sanitized */
                public function __construct(public array $sanitized) {}
            },
            validate: static function (mixed $clean) use ($validated): ValidationResult {
                $validated->append($clean);

                return self::validation([]);
            },
            transform: static fn(mixed $clean): TransformationResult => new readonly class (['email' => 'ana@example.com', 'name' => 'Ana']) implements TransformationResult {
                /** @param array<array-key, mixed> $transformed */
                public function __construct(public array $transformed) {}
            },
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );

        $result = $preparation->prepare(['email' => ' ANA@EXAMPLE.COM ', 'name' => 'ana']);

        self::assertTrue($result->isValid());
        self::assertInstanceOf(SignUp::class, $result->value);
        self::assertSame(['ana@example.com', 'Ana'], [$result->value->email, $result->value->name]);
        self::assertSame([['email' => 'ana@example.com', 'name' => 'ana']], $validated->getArrayCopy(), 'validation reads the sanitized data, not the result object');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValidationResultBecomesPreparationErrorsInItsOrder(): void
    {
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => $raw,
            validate: static fn(mixed $clean): ValidationResult => self::validation([
                ['email', 'required', 'The email is required.'],
                ['name', 'string.length_min', 'The name must be at least 2 characters.'],
            ]),
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): mixed => $ready,
        );

        $result = $preparation->prepare([]);

        self::assertFalse($result->isValid());
        self::assertNull($result->value);
        self::assertSame(
            [['email', 'required', 'The email is required.'], ['name', 'string.length_min', 'The name must be at least 2 characters.']],
            array_map(static fn(PreparationError $error): array => [$error->field, $error->code, $error->message], $result->errors),
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValidationResultThatIsInvalidWithoutErrorsIsRefused(): void
    {
        $preparation = new Preparation(
            sanitize: static fn(mixed $raw): mixed => $raw,
            validate: static fn(mixed $clean): ValidationResult => self::validation([], isValid: false),
            transform: static fn(mixed $clean): mixed => $clean,
            construct: static fn(mixed $ready): mixed => $ready,
        );

        try {
            $preparation->prepare([]);
            self::fail('An invalid result without errors was accepted.');
        } catch (NotAPreparationErrorException $error) {
            self::assertSame(FrameworkCode::NotAPreparationError, $error->errorCode);
            self::assertSame('[FW_9350] The validation phase returned a ValidationResult that is invalid and lists no error.', $error->getMessage());
        }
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

    #[Test]
    public function throughTheContractPortsTheGatewayRunsTheProcessorsInOrder(): void
    {
        $calls = new \ArrayObject();
        $preparation = Preparation::through(
            sanitizer: new readonly class ($calls) implements Sanitizer {
                /** @param \ArrayObject<int, string> $calls */
                public function __construct(private \ArrayObject $calls) {}

                /** @return array<array-key, string> */
                #[\Override]
                public function sanitize(mixed $input): array
                {
                    $this->calls->append('sanitize');

                    return array_map(static fn(mixed $value): string => is_string($value) ? trim($value) : '', is_array($input) ? $input : []);
                }
            },
            validator: new readonly class ($calls) implements Validator {
                /** @param \ArrayObject<int, string> $calls */
                public function __construct(private \ArrayObject $calls) {}

                #[\Override]
                public function validate(mixed $input): ValidationResult
                {
                    $this->calls->append('validate');

                    return PreparationTest::validationOf(is_array($input) && str_contains(self::text($input['email'] ?? null), '@') ? [] : [['email', 'email', 'The email is not valid.']]);
                }

                private static function text(mixed $value): string
                {
                    return is_string($value) ? $value : '';
                }
            },
            transformer: new readonly class ($calls) implements Transformer {
                /** @param \ArrayObject<int, string> $calls */
                public function __construct(private \ArrayObject $calls) {}

                /** @return array{email?: string, name?: string} */
                #[\Override]
                public function transform(mixed $object): array
                {
                    $this->calls->append('transform');

                    return is_array($object) ? ['email' => strtolower(self::field($object, 'email')), 'name' => self::field($object, 'name')] : [];
                }

                /** @param array<array-key, mixed> $fields */
                private static function field(array $fields, string $name): string
                {
                    return is_string($fields[$name] ?? null) ? $fields[$name] : '';
                }
            },
            construct: static fn(mixed $ready): SignUp => new SignUp(email: self::field($ready, 'email'), name: self::field($ready, 'name')),
        );

        $prepared = $preparation->prepare(['email' => ' Ana@Example.COM ', 'name' => ' Ana ']);
        $rejected = $preparation->prepare(['email' => 'ana', 'name' => 'Ana']);

        self::assertEquals(new SignUp(email: 'ana@example.com', name: 'Ana'), $prepared->value);
        self::assertSame(['The email is not valid.'], array_map(static fn(PreparationError $error): string => $error->message, $rejected->errors));
        self::assertSame(['sanitize', 'validate', 'transform', 'sanitize', 'validate'], $calls->getArrayCopy(), 'a rejected input is never transformed');
    }

    #[Test]
    public function throughWithoutATransformerTheCleanInputReachesTheConstructPhase(): void
    {
        $preparation = Preparation::through(
            sanitizer: new readonly class implements Sanitizer {
                #[\Override]
                public function sanitize(mixed $input): mixed
                {
                    return is_string($input) ? trim($input) : $input;
                }
            },
            validator: new readonly class implements Validator {
                /** @return list<PreparationError> */
                #[\Override]
                public function validate(mixed $input): array
                {
                    return [];
                }
            },
            transformer: null,
            construct: static fn(mixed $ready): string => 'dpo:' . (is_string($ready) ? $ready : ''),
        );

        self::assertSame('dpo:ana', $preparation->prepare('  ana  ')->value);
    }

    /** @param list<array{string, string, string}> $errors field, code, message */
    public static function validationOf(array $errors): ValidationResult
    {
        return self::validation($errors);
    }

    /** @param list<array{string, string, string}> $errors field, code, message */
    private static function validation(array $errors, ?bool $isValid = null): ValidationResult
    {
        $list = array_map(
            static fn(array $error): ValidationError => new readonly class ($error[0], $error[1], $error[2]) implements ValidationError {
                public function __construct(public string $field, public string $code, public string $message) {}
            },
            $errors,
        );

        return new readonly class ($list, $isValid ?? $list === []) implements ValidationResult {
            /** @param list<ValidationError> $errors */
            public function __construct(public array $errors, public bool $isValid) {}
        };
    }
}
