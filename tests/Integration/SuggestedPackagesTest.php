<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Integration;

use ArrayObject;
use KaririCode\Async\Core\PromiseFactory;
use KaririCode\EventLoop\LoopFactory;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\FrameworkException;
use KaririCode\Framework\Tests\Support\SignUp;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Sanitizer\Integration\SanitizationProcessor;
use KaririCode\Transformer\Core\TransformerEngine;
use KaririCode\Transformer\Integration\TransformationProcessor;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Integration\ValidationProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The ports of kariricode/contract with the packages that composer.json
 * suggests for them, as an application installs them: the processors of
 * kariricode/sanitizer, validator and transformer behind
 * Preparation::through(), and the promises of kariricode/async behind
 * Flow::runAsync(). The other suites test the ports with doubles.
 */
#[CoversClass(Preparation::class)]
#[CoversClass(Flow::class)]
final class SuggestedPackagesTest extends TestCase
{
    #[Test]
    public function anInputGoesThroughTheThreeProcessorsIntoTheFlow(): void
    {
        $result = self::flow()->run(['email' => ' Ana@Example.COM ', 'name' => ' Ana Maria ']);

        self::assertFalse($result->isRejected());
        self::assertSame(['to' => 'ana@example.com', 'folder' => 'ana-maria'], $result->run?->state->data);
    }

    #[Test]
    #[Group('fail-closed')]
    public function whatTheValidatorRefusesBecomesTheErrorsOfTheResultAndNoStageRuns(): void
    {
        /** @var ArrayObject<int, string> $ran */
        $ran = new ArrayObject();

        $result = self::flow($ran)->run(['email' => 'not an address', 'name' => '  ']);

        self::assertTrue($result->isRejected());
        self::assertNull($result->run);
        self::assertSame(['email', 'name'], array_values(array_unique(array_map(static fn(PreparationError $error): string => $error->field, $result->errors))));
        self::assertSame([], $ran->getArrayCopy());
    }

    #[Test]
    public function theFlowRunsOnTheEventLoopToTheResultThatRunGives(): void
    {
        $loop = LoopFactory::create();
        $flow = self::flow();
        $input = ['email' => 'ana@example.com', 'name' => 'ana'];
        /** @var ArrayObject<int, mixed> $settled */
        $settled = new ArrayObject();

        $flow->runAsync(input: $input, promises: new PromiseFactory($loop))->then(
            static function (FlowResult $result) use ($settled): void {
                $settled[] = $result->run?->state->data;
            },
            static function (\Throwable $error) use ($settled): void {
                $settled[] = $error;
            },
        );
        self::assertCount(0, $settled, 'nothing settles before the loop runs');
        $loop->run();

        self::assertSame([$flow->run($input)->run?->state->data], $settled->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStageThatFailsOnTheEventLoopRejectsThePromise(): void
    {
        $loop = LoopFactory::create();
        $flow = new Flow(
            preparation: self::preparation(),
            pipeline: new StatePipeline([Stage::data('mail', static fn(): array => throw new \RuntimeException('mail server down'))]),
            retention: RetentionPolicy::full(),
        );
        /** @var ArrayObject<int, \Throwable> $failures */
        $failures = new ArrayObject();

        $flow->runAsync(input: ['email' => 'ana@example.com', 'name' => 'ana'], promises: new PromiseFactory($loop))->then(
            null,
            static function (\Throwable $error) use ($failures): void {
                $failures[] = $error;
            },
        );
        $loop->run();

        self::assertCount(1, $failures);
        self::assertInstanceOf(FrameworkException::class, $failures[0]);
        self::assertSame(FrameworkCode::from(9343)->value, $failures[0]->getCode());
    }

    /** @param ArrayObject<int, string>|null $ran the stages that ran */
    private static function flow(?ArrayObject $ran = null): Flow
    {
        return new Flow(preparation: self::preparation(), pipeline: new StatePipeline([
            Stage::data('welcome', static function (mixed $signUp) use ($ran): array {
                $ran?->append('welcome');
                self::assertInstanceOf(SignUp::class, $signUp);

                return ['to' => $signUp->email, 'folder' => $signUp->name];
            }),
        ]), retention: RetentionPolicy::full());
    }

    private static function preparation(): Preparation
    {
        return Preparation::through(
            sanitizer: new SanitizationProcessor(new SanitizerEngine(), ['email' => ['trim', 'lower_case'], 'name' => ['trim']]),
            validator: new ValidationProcessor(new ValidatorEngine(), ['email' => ['required', 'email'], 'name' => ['required']]),
            transformer: new TransformationProcessor(new TransformerEngine(), ['name' => ['kebab_case']]),
            construct: static fn(array $ready): SignUp => new SignUp(email: self::text($ready['email'] ?? null), name: self::text($ready['name'] ?? null)),
        );
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }
}
