<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Unit\Core\State;

use DateTimeImmutable;
use KaririCode\Framework\Core\State\HistoryProtection;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\PayloadValue;
use KaririCode\Framework\Core\State\ProcessingError;
use KaririCode\Framework\Core\State\RetentionMode;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\Framework\Core\State\StateTransition;
use KaririCode\Framework\Core\State\SystemClock;
use KaririCode\Framework\Core\State\TransitionMeta;
use KaririCode\Framework\Exception\FlowConfigurationException;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Exception\FrameworkCode;
use KaririCode\Framework\Exception\UnhashableDataException;
use KaririCode\Framework\Tests\Support\FrozenClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PayloadState::class)]
#[CoversClass(PayloadValue::class)]
#[CoversClass(StateTransition::class)]
#[CoversClass(RetentionPolicy::class)]
#[CoversClass(ProcessingError::class)]
#[CoversClass(SystemClock::class)]
#[CoversClass(TransitionMeta::class)]
#[CoversClass(HistoryProtection::class)]
final class PayloadStateTest extends TestCase
{
    // ── Creation ─────────────────────────────────────────────────────────

    #[Test]
    public function theFirstVersionHashesItsDataAndHasNoHistory(): void
    {
        $state = PayloadState::create(data: ['total' => 10], metadata: ['correlation_id' => 'c-1', 'attempt' => 2, 'retry' => false, 'ratio' => 0.5, 'none' => null]);

        self::assertSame(['total' => 10], $state->data);
        self::assertSame(1, $state->version);
        self::assertSame(hash('sha256', serialize(['total' => 10])), $state->hash);
        self::assertSame([], $state->history);
        self::assertSame([], $state->errors);
        self::assertFalse($state->hasErrors());
        self::assertSame(['correlation_id' => 'c-1', 'attempt' => 2, 'retry' => false, 'ratio' => 0.5, 'none' => null], $state->metadata);
        self::assertSame(RetentionMode::Full, $state->retention->mode);
        self::assertGreaterThan(0, $state->timestamp);
    }

    /** @param array<array-key, mixed> $metadata */
    #[Test]
    #[DataProvider('invalidMetadata')]
    #[Group('fail-closed')]
    public function metadataThatIsNotAMapOfScalarsIsRefused(array $metadata, string $entry): void
    {
        try {
            PayloadState::create(data: 1, metadata: $metadata);
            self::fail('The metadata was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidMetadata, $error->errorCode);
            self::assertSame('[FW_9330] The metadata entry ' . $entry . ' needs a non-empty string key and a scalar or null value.', $error->getMessage());
        }
    }

    /** @return iterable<string, array{array<array-key, mixed>, string}> */
    public static function invalidMetadata(): iterable
    {
        yield 'an integer key' => [['ok' => 1, 7 => 'x'], '"#7"'];
        yield 'an empty key' => [['' => 'x'], '""'];
        yield 'an array value' => [['user' => ['id' => 1]], '"user"'];
        yield 'an object value' => [['user' => new \stdClass()], '"user"'];
    }

    #[Test]
    #[Group('fail-closed')]
    public function dataThatDoesNotSerializeIsRefused(): void
    {
        try {
            PayloadState::create(data: ['callback' => static fn(): int => 1]);
            self::fail('A closure was hashed.');
        } catch (UnhashableDataException $error) {
            self::assertSame(FrameworkCode::UnhashableData, $error->errorCode);
            self::assertInstanceOf(\Exception::class, $error->getPrevious());
        }
    }

    // ── Transform ────────────────────────────────────────────────────────

    #[Test]
    public function transformReturnsANewVersionAndLeavesTheOriginalAsItWas(): void
    {
        $state = PayloadState::create(data: 10, metadata: ['correlation_id' => 'c-1']);
        $first = $state->withError(new ProcessingError(stage: 'audit', type: 'LogicException', code: 7, message: 'late'));
        $next = $first->transform(static fn(int $total): int => $total + 2);

        self::assertNotSame($first, $next);
        self::assertSame(10, $first->data);
        self::assertSame(1, $first->version);
        self::assertSame([], $first->history);
        self::assertSame(12, $next->data);
        self::assertSame(2, $next->version);
        self::assertSame(hash('sha256', serialize(12)), $next->hash);
        self::assertSame($first->metadata, $next->metadata);
        self::assertSame($first->errors, $next->errors);
        self::assertGreaterThanOrEqual($first->timestamp, $next->timestamp);
        self::assertCount(1, $next->history);

        $transition = $next->history[0];
        self::assertSame(2, $transition->version);
        self::assertSame($state->hash, $transition->inputHash);
        self::assertSame($next->hash, $transition->outputHash);
        self::assertSame(12, $transition->snapshot);
        self::assertSame($next->timestamp, $transition->timestamp);
        self::assertNull($transition->targetVersion);
        self::assertFalse($transition->isReversion());
    }

    #[Test]
    public function aStateCannotBeChangedInPlace(): void
    {
        $state = PayloadState::create(data: ['total' => 10]);

        try {
            (static function (PayloadState $state): void {
                /** @phpstan-ignore assign.propertyProtectedSet (writing a readonly property is the point) */
                $state->version = 9;
            })($state);
            self::fail('A readonly property was written.');
        } catch (\Error $error) {
            self::assertStringContainsString('readonly', $error->getMessage());
        }

        self::assertSame(1, $state->version);
    }

    #[Test]
    public function versionsGrowByOneAndTheHashChainHoldsUnderFullRetention(): void
    {
        $state = PayloadState::create(data: 0);

        for ($i = 1; $i <= 5; ++$i) {
            $state = $state->transform(static fn(int $n): int => $n + 1);
        }

        self::assertSame(6, $state->version);
        self::assertSame(5, $state->data);
        self::assertCount(5, $state->history);
        self::assertSame([2, 3, 4, 5, 6], array_map(static fn(StateTransition $t): int => $t->version, $state->history));

        foreach (array_slice($state->history, 1) as $index => $transition) {
            self::assertSame($state->history[$index]->outputHash, $transition->inputHash);
        }

        self::assertTrue($state->hasIntactHistory());
    }

    #[Test]
    public function fieldChangesMatchFullPublicationAndDetachScalarAliases(): void
    {
        $n = 20;
        $data = ['n' => null, 'items' => [['qty' => 1]], 9 => 0];
        unset($data[9]);
        $clock = new FrozenClock(new DateTimeImmutable('@1000000000'));
        $state = PayloadState::create(data: $data, clock: $clock);
        $next = $state->replaceFields(['n' => &$n]);
        $n = 42;
        self::assertEquals($state->transform(static fn(array $row): array => array_replace($row, ['n' => 20])), $next);
        self::assertEquals($next->advance(), $next->replaceFields([]));
        $copy = $next->data;
        self::assertIsArray($copy);
        $copy[] = 3;
        self::assertSame(10, array_key_last($copy));
        $nested = $next->replaceFields(['new' => 1, 'items' => [['qty' => &$n]]]);
        $n = 99;
        self::assertSame(['n' => 20, 'items' => [['qty' => 42]], 'new' => 1], $nested->data);
        self::assertSame($next->data, $nested->revertTo(2)?->data);
        self::assertTrue($nested->hasIntactHistory());
        self::assertSame($data, $state->data);
    }

    #[Test]
    public function replacingAFieldCannotSmuggleMutableObjects(): void
    {
        $state = PayloadState::create(data: ['n' => 10, 'item' => null]);
        $this->expectException(UnhashableDataException::class);
        $state->replaceFields(['n' => 20, 'item' => new \stdClass()]);
    }

    #[Test]
    public function replacingFieldsRequiresAnArray(): void
    {
        $this->expectException(UnhashableDataException::class);
        PayloadState::create(data: 10)->replaceFields([]);
    }

    #[Test]
    public function advanceRecordsTheSameTransitionAsAnIdentityTransform(): void
    {
        $n = 10;
        $clock = new FrozenClock(new DateTimeImmutable('@1000000000'));
        $state = PayloadState::create(data: ['n' => &$n], metadata: ['id' => 3], clock: $clock);
        $n = 42;
        $next = $state->advance();
        self::assertEquals($state->transform(static fn(array $data): array => $data), $next);
        self::assertSame(2, $next->version);
        self::assertSame($state->hash, $next->hash);
        self::assertSame(['n' => 10], $next->history[0]->snapshot);
        self::assertSame(['n' => 10], $next->advance()->revertTo(2)?->data);
        self::assertTrue($next->hasIntactHistory());
        self::assertSame([], PayloadState::create(data: 1, retention: RetentionPolicy::disabled())->advance()->history);
    }

    #[Test]
    public function sealedRollbackHashesTheActualOpenedValue(): void
    {
        $n = 42;
        $protection = new HistoryProtection(
            seal: static fn(array $input): string => 'sealed',
            unseal: static function (string $sealed) use (&$n): array {
                return ['n' => &$n];
            },
        );
        $state = PayloadState::create(data: ['n' => 10], retention: RetentionPolicy::full()->sealedWith($protection))->advance();
        self::assertSame('sealed', $state->history[0]->snapshot);
        $restored = $state->revertTo(2);
        self::assertNotNull($restored);
        $n = 77;
        self::assertSame(['n' => 42], $restored->data);
        self::assertSame(hash('sha256', serialize(['n' => 42])), $restored->hash);
        self::assertFalse($state->hasIntactHistory());
    }

    #[Test]
    public function capturePreservesAppendKeysEvenWhenAliasesRequireReplacement(): void
    {
        $plain = [0 => 10, 9 => 20];
        unset($plain[9]);
        $n = 10;
        $alias = [0 => &$n, 9 => 20];
        unset($alias[9]);
        $input = ['plain' => $plain, 'alias' => $alias, 9 => 20];
        unset($input[9]);
        $state = PayloadState::create(data: $input)->transform(static fn(array $data): array => $data);
        $n = 42;

        foreach ([$state->data, $state->history[0]->snapshot, $state->revertTo(2)?->data] as $copy) {
            self::assertIsArray($copy);
            self::assertSame(['plain' => [10], 'alias' => [10]], $copy);
            $copy[] = 30;
            self::assertSame(10, array_key_last($copy));
            foreach (['plain', 'alias'] as $key) {
                self::assertIsArray($copy[$key]);
                $copy[$key][] = 30;
                self::assertSame([0 => 10, 10 => 30], $copy[$key]);
            }
        }
        self::assertSame(42, $alias[0]);
    }

    #[Test]
    public function readersAndCallbacksCannotChangePublishedArrays(): void
    {
        $total = 10;
        $order = ['total' => &$total];
        $state = PayloadState::create(data: ['order' => &$order]);
        $next = $state->transform(static function (array $data) use (&$order): array {
            self::assertIsArray($data['order']);
            $data['order']['total'] = 20;

            return ['a' => &$order, 'b' => &$order];
        });
        $total = 42;
        $read = $next->data;
        self::assertIsArray($read);
        self::assertIsArray($read['a']);
        $read['a']['total'] = 11;
        $snapshot = $next->history[0]->snapshot;
        self::assertIsArray($snapshot);
        self::assertIsArray($snapshot['b']);
        $snapshot['b']['total'] = 12;
        self::assertSame(['order' => ['total' => 10]], $state->data);
        $expected = ['a' => ['total' => 10], 'b' => ['total' => 10]];
        self::assertSame($expected, $next->data);
        self::assertSame($expected, $next->history[0]->snapshot);
        self::assertSame($expected, $next->revertTo(2)?->data);
        self::assertTrue($next->hasIntactHistory());
    }

    #[Test]
    public function aMutableResultIsRefusedEvenWhenRetentionIsDisabled(): void
    {
        $state = PayloadState::create(data: 1, retention: RetentionPolicy::disabled());
        try {
            $state->transform(static fn(int $value): \stdClass => new \stdClass());
            self::fail('Published a mutable result.');
        } catch (UnhashableDataException $error) {
            self::assertSame(FrameworkCode::UnhashableData, $error->errorCode);
            self::assertSame(1, $state->data);
            self::assertTrue($state->hasIntactHistory());
        }
    }

    #[Test]
    public function mutableObjectsCannotEnterThroughArrays(): void
    {
        $this->expectException(UnhashableDataException::class);
        PayloadState::create(data: ['order' => new \stdClass()]);
    }

    #[Test]
    public function aTypedRecordSurvivesReadsAndRollback(): void
    {
        $record = new \KaririCode\Framework\Tests\Support\SignUp('a@example.org', 'Ana');
        $state = PayloadState::create(data: $record)->transform(static fn($input) => $input);
        self::assertSame($record, $state->data);
        self::assertSame($record, $state->history[0]->snapshot);
        self::assertSame($record, $state->revertTo(2)?->data);
    }

    #[Test]
    public function readonlyRecordsCannotHideAliases(): void
    {
        $n = 10;
        $record = new \KaririCode\Framework\Tests\Support\PayloadRecord(['n' => &$n]);
        $this->expectException(UnhashableDataException::class);
        PayloadState::create(data: $record);
    }

    #[Test]
    public function readonlyRecordsCannotHideMutableChildren(): void
    {
        $record = new \KaririCode\Framework\Tests\Support\PayloadRecord([new \stdClass()]);
        $this->expectException(UnhashableDataException::class);
        PayloadState::create(data: $record);
    }

    #[Test]
    public function reopeningCannotInjectObjectsIntoRollback(): void
    {
        $protection = new HistoryProtection(seal: static fn(int $n): int => $n, unseal: static fn(): \stdClass => new \stdClass());
        $state = PayloadState::create(data: 1, retention: RetentionPolicy::full()->sealedWith($protection))->transform(static fn(int $n): int => $n);
        $this->expectException(UnhashableDataException::class);
        $state->revertTo(2);
    }

    #[Test]
    public function recursiveArraysAreRefused(): void
    {
        $data = [];
        $data['self'] = &$data;
        $this->expectException(UnhashableDataException::class);
        PayloadState::create(data: $data);
    }

    #[Test]
    public function sealingCannotPublishMutableSnapshots(): void
    {
        $protection = new HistoryProtection(seal: static fn(int $n): \stdClass => new \stdClass(), unseal: static fn(): int => 1);
        $state = PayloadState::create(data: 1, retention: RetentionPolicy::full()->sealedWith($protection));
        $this->expectException(UnhashableDataException::class);
        $state->transform(static fn(int $n): int => $n);
    }

    #[Test]
    public function aTransitionThatDoesNotStartWhereTheLastEndedBreaksTheChain(): void
    {
        $state = PayloadState::create(data: 1)->transform(static fn(int $n): int => $n + 1)->transform(static fn(int $n): int => $n + 1);
        $forged = new StateTransition(version: 3, timestamp: 1, inputHash: str_repeat('0', 64), outputHash: hash('sha256', serialize(3)), snapshot: 3);
        $broken = (new \ReflectionClass(PayloadState::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PayloadState::class, 'history'))->setValue($broken, [$state->history[0], $forged]);
        (new \ReflectionProperty(PayloadState::class, 'retention'))->setValue($broken, $state->retention);
        (new \ReflectionProperty(PayloadState::class, 'version'))->setValue($broken, 3);
        (new \ReflectionProperty(PayloadState::class, 'hash'))->setValue($broken, $state->hash);

        self::assertTrue($state->hasIntactHistory());
        self::assertFalse($broken->hasIntactHistory());
    }

    #[Test]
    public function theNewestTransitionMustEndAtTheStateHash(): void
    {
        $state = PayloadState::create(data: 1)->transform(static fn(int $n): int => $n + 1);
        $broken = (new \ReflectionClass(PayloadState::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(PayloadState::class, 'history'))->setValue($broken, $state->history);
        (new \ReflectionProperty(PayloadState::class, 'retention'))->setValue($broken, $state->retention);
        (new \ReflectionProperty(PayloadState::class, 'version'))->setValue($broken, 2);
        (new \ReflectionProperty(PayloadState::class, 'hash'))->setValue($broken, str_repeat('f', 64));

        self::assertFalse($broken->hasIntactHistory());
    }

    #[Test]
    public function anEmptyHistoryIsIntact(): void
    {
        self::assertTrue(PayloadState::create(data: 1)->hasIntactHistory());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTransformThatReturnsDataThatDoesNotSerializeIsRefused(): void
    {
        $state = PayloadState::create(data: 1);

        try {
            $state->transform(static fn(int $n): \Closure => static fn(): int => $n);
            self::fail('A closure was hashed.');
        } catch (FlowException $error) {
            self::assertSame(FrameworkCode::UnhashableData, $error->errorCode);
        }
    }

    // ── Errors ───────────────────────────────────────────────────────────

    #[Test]
    public function anErrorKeepsTheVersionTheHashTheDataAndTheTimestamp(): void
    {
        $state = PayloadState::create(data: ['total' => 10])->transform(static fn(array $data): array => $data);
        $error = ProcessingError::of(stage: 'payment', error: new \RuntimeException('declined', 402));
        $failed = $state->withError($error);

        self::assertSame($state->version, $failed->version);
        self::assertSame($state->hash, $failed->hash);
        self::assertSame($state->data, $failed->data);
        self::assertSame($state->timestamp, $failed->timestamp);
        self::assertSame($state->history, $failed->history);
        self::assertSame([$error], $failed->errors);
        self::assertTrue($failed->hasErrors());
        self::assertSame([], $state->errors);
        self::assertSame(['payment', \RuntimeException::class, 402, 'declined'], [$error->stage, $error->type, $error->code, $error->message]);

        $second = new ProcessingError(stage: 'ledger', type: 'LogicException', code: 0, message: 'x');
        self::assertSame([$error, $second], $failed->withError($second)->errors);
    }

    #[Test]
    public function anExceptionCodeThatIsNoIntegerBecomesZero(): void
    {
        $pdo = new \PDOException('SQLSTATE');
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, '42S02');

        self::assertSame(0, ProcessingError::of(stage: 'persist', error: $pdo)->code);
    }

    // ── Revert ───────────────────────────────────────────────────────────

    #[Test]
    public function revertingCreatesANewHigherVersionWithTheOldData(): void
    {
        $v1 = PayloadState::create(data: 'a');
        $v2 = $v1->transform(static fn(string $s): string => 'b');
        $v3 = $v2->transform(static fn(string $s): string => 'c');
        $v4 = $v3->revertTo(2);

        self::assertNotNull($v4);
        self::assertSame('b', $v4->data);
        self::assertSame(4, $v4->version);
        self::assertSame($v2->hash, $v4->hash);
        self::assertSame($v3->metadata, $v4->metadata);
        self::assertCount(3, $v4->history);

        $reversion = $v4->history[2];
        self::assertSame(4, $reversion->version);
        self::assertSame(2, $reversion->targetVersion);
        self::assertTrue($reversion->isReversion());
        self::assertSame($v3->hash, $reversion->inputHash);
        self::assertSame($v2->hash, $reversion->outputHash);
        self::assertSame('b', $reversion->snapshot);
        self::assertSame($v4->timestamp, $reversion->timestamp);
        self::assertTrue($v4->hasIntactHistory());
        self::assertSame('c', $v3->data);
        self::assertSame(3, $v3->version);
    }

    #[Test]
    public function revertingKeepsTheErrors(): void
    {
        $error = new ProcessingError(stage: 's', type: 'T', code: 1, message: 'm');
        $state = PayloadState::create(data: 1)->transform(static fn(int $n): int => 2)->withError($error);

        self::assertSame([$error], $state->revertTo(2)?->errors);
    }

    #[Test]
    public function aVersionTheHistoryDidNotKeepCannotBeReverted(): void
    {
        $state = PayloadState::create(data: 1)->transform(static fn(int $n): int => 2);

        self::assertNull($state->revertTo(1));
        self::assertNull($state->revertTo(3));
        self::assertNull(PayloadState::create(data: 1, retention: RetentionPolicy::disabled())->transform(static fn(int $n): int => 2)->revertTo(2));
    }

    #[Test]
    public function theHistoryCanBePurged(): void
    {
        $state = PayloadState::create(data: ['password' => 'p'])->transform(static fn(array $data): array => ['password' => 'hashed']);
        $purged = $state->withoutHistory();

        self::assertSame([], $purged->history);
        self::assertSame($state->version, $purged->version);
        self::assertSame($state->hash, $purged->hash);
        self::assertSame($state->data, $purged->data);
        self::assertSame($state->timestamp, $purged->timestamp);
        self::assertSame($state->errors, $purged->errors);
        self::assertSame($state->metadata, $purged->metadata);
        self::assertCount(1, $state->history);
    }

    // ── Retention ────────────────────────────────────────────────────────

    #[Test]
    public function boundedRetentionKeepsTheMostRecentTransitions(): void
    {
        $state = PayloadState::create(data: 0, retention: RetentionPolicy::bounded(2));

        for ($i = 1; $i <= 4; ++$i) {
            $state = $state->transform(static fn(int $n): int => $n + 1);
        }

        self::assertSame(5, $state->version);
        self::assertSame([4, 5], array_map(static fn(StateTransition $t): int => $t->version, $state->history));
        self::assertSame(RetentionMode::Bounded, $state->retention->mode);
        self::assertSame(2, $state->retention->limit);
        self::assertTrue($state->hasIntactHistory());
        self::assertSame(3, $state->revertTo(4)?->data);
        self::assertNull($state->revertTo(3));
    }

    #[Test]
    public function aBoundOfOneKeepsTheLastTransitionOnly(): void
    {
        $state = PayloadState::create(data: 0, retention: RetentionPolicy::bounded(1))
            ->transform(static fn(int $n): int => 1)
            ->transform(static fn(int $n): int => 2);

        self::assertSame([3], array_map(static fn(StateTransition $t): int => $t->version, $state->history));
    }

    #[Test]
    #[DataProvider('invalidBounds')]
    #[Group('fail-closed')]
    public function aBoundBelowOneIsRefused(int $last): void
    {
        try {
            RetentionPolicy::bounded($last);
            self::fail('The bound was accepted.');
        } catch (FlowConfigurationException $error) {
            self::assertSame(FrameworkCode::InvalidRetention, $error->errorCode);
        }
    }

    /** @return iterable<string, array{int}> */
    public static function invalidBounds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-3];
    }

    #[Test]
    public function disabledRetentionKeepsNoHistoryWhileTheVersionGrows(): void
    {
        $state = PayloadState::create(data: 0, retention: RetentionPolicy::disabled())
            ->transform(static fn(int $n): int => 1)
            ->transform(static fn(int $n): int => 2);

        self::assertSame(3, $state->version);
        self::assertSame([], $state->history);
        self::assertSame(RetentionMode::Disabled, $state->retention->mode);
        self::assertSame(0, $state->retention->limit);
        self::assertNull($state->retention->keep);
    }

    #[Test]
    public function sampledRetentionKeepsWhatThePredicateAccepts(): void
    {
        $policy = RetentionPolicy::sampled(static fn(TransitionMeta $meta): bool => $meta->version % 2 === 0);
        $state = PayloadState::create(data: 0, retention: $policy);

        for ($i = 1; $i <= 4; ++$i) {
            $state = $state->transform(static fn(int $n): int => $n + 1);
        }

        self::assertSame([2, 4], array_map(static fn(StateTransition $t): int => $t->version, $state->history));
        self::assertSame(RetentionMode::Sampled, $policy->mode);
        self::assertSame(0, $policy->limit);
    }

    #[Test]
    public function fullRetentionHasNoLimitAndNoPredicate(): void
    {
        $policy = RetentionPolicy::full();

        self::assertSame(RetentionMode::Full, $policy->mode);
        self::assertSame(0, $policy->limit);
        self::assertNull($policy->keep);
    }

    #[Test]
    public function theSampledPredicateSeesTheVersionTheTimeAndWhetherItIsAReversionOnly(): void
    {
        /** @var \ArrayObject<int, array{int, int, bool}> $seen */
        $seen = new \ArrayObject();
        $policy = RetentionPolicy::sampled(static function (TransitionMeta $meta) use ($seen): bool {
            $seen[] = [$meta->version, $meta->timestamp, $meta->isRevert];

            return true;
        });
        $state = PayloadState::create(data: 1, retention: $policy, clock: self::clock())->transform(static fn(int $n): int => $n + 1);
        $state->revertTo(2);

        self::assertSame([[2, self::EPOCH_NS, false], [3, self::EPOCH_NS, true]], $seen->getArrayCopy());
    }

    // ── Time ─────────────────────────────────────────────────────────────

    #[Test]
    public function timestampsAreNanosecondsSinceTheEpochFromTheClock(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-12-12T10:00:00.123456+00:00'));
        $state = PayloadState::create(data: 1, clock: $clock);
        $next = $state->transform(static fn(int $n): int => $n + 1);

        self::assertSame(1_797_069_600_123_456_000, $state->timestamp);
        self::assertSame(1_797_069_600_123_456_000, $next->timestamp);
        self::assertSame(1_797_069_600_123_456_000, $next->history[0]->timestamp);
    }

    #[Test]
    public function everySuccessorReadsTheClockTheFirstVersionWasGiven(): void
    {
        $state = PayloadState::create(data: 1, clock: self::clock())->transform(static fn(int $n): int => $n + 1);
        $later = $state->withError(new ProcessingError(stage: 'audit', type: 'RuntimeException', code: 0, message: 'x'))->withoutHistory()->transform(static fn(int $n): int => $n + 1);

        self::assertSame(self::EPOCH_NS, $state->timestamp);
        self::assertSame(self::EPOCH_NS, $later->timestamp);
        self::assertSame(self::EPOCH_NS, $state->revertTo(2)?->timestamp);
    }

    #[Test]
    public function withoutAClockAStateReadsTheSystemClock(): void
    {
        $before = (int) (microtime(true) * 1_000_000) * 1000;
        $state = PayloadState::create(data: 1);
        $after = (int) (microtime(true) * 1_000_000) * 1000;

        self::assertGreaterThanOrEqual($before - 1_000_000, $state->timestamp);
        self::assertLessThanOrEqual($after + 1_000_000, $state->timestamp);
        self::assertGreaterThanOrEqual($state->timestamp, $state->transform(static fn(int $n): int => $n + 1)->timestamp);
    }

    // ── Sealed history ───────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aSealingPolicyKeepsSnapshotsSealedAndOpensThemToRevertAndToVerify(): void
    {
        $policy = RetentionPolicy::full()->sealedWith(self::reversal());
        $v1 = PayloadState::create(data: ['email' => 'ana@example.com', 'total' => 1], retention: $policy);
        $v2 = $v1->transform(static fn(array $d): array => array_replace($d, ['total' => 2]));
        $v3 = $v2->transform(static fn(array $d): array => array_replace($d, ['email' => 'bia@example.com']));

        self::assertSame(['email' => 'moc.elpmaxe@ana', 'total' => 2], $v3->history[0]->snapshot);
        self::assertSame(['email' => 'moc.elpmaxe@aib', 'total' => 2], $v3->history[1]->snapshot);
        self::assertSame($v2->hash, $v3->history[0]->outputHash);
        self::assertTrue($v3->hasIntactHistory());
        self::assertSame(['email' => 'ana@example.com', 'total' => 2], $v3->revertTo(2)?->data);
        self::assertSame(['email' => 'ana@example.com', 'total' => 2], $v3->retention->open($v3->history[0]->snapshot));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSnapshotThatDoesNotOpenToItsDataBreaksTheChain(): void
    {
        $leaky = new HistoryProtection(
            seal: static fn(array $d): array => array_replace($d, ['email' => self::reversed($d['email'])]),
            unseal: static fn(array $d): array => $d,
        );
        $state = PayloadState::create(data: ['email' => 'ana@example.com'], retention: RetentionPolicy::full()->sealedWith($leaky))->transform(static fn(array $d): array => $d + ['n' => 1]);

        self::assertFalse($state->hasIntactHistory());
    }

    #[Test]
    public function boundedAndSampledPoliciesSealWhatTheyKeep(): void
    {
        $protection = self::reversal();

        foreach ([RetentionPolicy::bounded(1)->sealedWith($protection), RetentionPolicy::sampled(static fn(TransitionMeta $meta): bool => true)->sealedWith($protection)] as $policy) {
            $state = PayloadState::create(data: ['email' => 'ana@example.com'], retention: $policy)->transform(static fn(array $d): array => $d + ['n' => 1]);

            self::assertSame(['email' => 'moc.elpmaxe@ana', 'n' => 1], $state->history[0]->snapshot);
            self::assertTrue($state->hasIntactHistory());
        }
    }

    #[Test]
    public function sealingKeepsTheModeTheLimitAndThePredicate(): void
    {
        $keep = static fn(TransitionMeta $meta): bool => true;
        $protection = self::reversal();
        $sampled = RetentionPolicy::sampled($keep)->sealedWith($protection);

        self::assertSame(RetentionMode::Sampled, $sampled->mode);
        self::assertSame($keep, $sampled->keep);
        self::assertSame($protection, $sampled->protection);
        self::assertSame(3, RetentionPolicy::bounded(3)->sealedWith($protection)->limit);
        self::assertNull(RetentionPolicy::full()->protection);
        self::assertSame('as kept', RetentionPolicy::full()->open('as kept'));
        self::assertSame([], RetentionPolicy::disabled()->sealedWith($protection)->retain([], new StateTransition(version: 2, timestamp: 1, inputHash: 'a', outputHash: 'b', snapshot: ['email' => 'x'])));
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** 2001-09-09T01:46:40Z, the Unix time 1,000,000,000, in nanoseconds. */
    private const int EPOCH_NS = 1_000_000_000_000_000_000;

    private static function clock(): FrozenClock
    {
        return new FrozenClock(new DateTimeImmutable('@1000000000'));
    }

    private static function reversed(mixed $text): string
    {
        return is_string($text) ? strrev($text) : '';
    }

    /** A reversible seal of the suites: the email reversed in place, the key order kept. */
    private static function reversal(): HistoryProtection
    {
        return new HistoryProtection(
            seal: static fn(array $d): array => array_replace($d, ['email' => self::reversed($d['email'])]),
            unseal: static fn(array $d): array => array_replace($d, ['email' => self::reversed($d['email'])]),
        );
    }
}
