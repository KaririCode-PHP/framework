<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\Async\Promise;
use KaririCode\Contract\Async\PromiseFactory;
use Throwable;

/**
 * kariricode/contract's promise factory on a TaskQueue: settled
 * QueuedPromises, and pending ones the suite settles itself.
 */
final readonly class QueuedPromiseFactory implements PromiseFactory
{
    public function __construct(public TaskQueue $tasks) {}

    /**
     * @template T
     *
     * @param T|Promise<T> $value
     *
     * @return QueuedPromise<T>
     */
    #[\Override]
    public function resolved(mixed $value): Promise
    {
        /** @var QueuedPromise<T> $promise */
        $promise = new QueuedPromise($this->tasks);
        $promise->resolve($value);

        return $promise;
    }

    /** @return QueuedPromise<never> */
    #[\Override]
    public function rejected(Throwable $reason): Promise
    {
        /** @var QueuedPromise<never> $promise */
        $promise = new QueuedPromise($this->tasks);
        $promise->reject($reason);

        return $promise;
    }

    /** @return QueuedPromise<mixed> a promise the suite settles with resolve() or reject() */
    public function pending(): QueuedPromise
    {
        /** @var QueuedPromise<mixed> $promise */
        $promise = new QueuedPromise($this->tasks);

        return $promise;
    }
}
