<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use Closure;
use KaririCode\Contract\Async\Promise;
use Throwable;

/**
 * kariricode/contract's promise on a TaskQueue, after Promises/A+: it
 * settles once, its handlers run on the queue after then() returns, a
 * handler that throws rejects the next promise, and a promise given to
 * resolve() or returned by a handler is adopted.
 *
 * @template TValue
 *
 * @implements Promise<TValue>
 */
final class QueuedPromise implements Promise
{
    private bool $locked = false;

    private bool $settled = false;

    /** @var TValue */
    private mixed $value;

    private ?Throwable $reason = null;

    /** @var list<Closure(): void> */
    private array $waiting = [];

    public function __construct(private readonly TaskQueue $tasks) {}

    /** Settles as `$value`: fulfilled with it, or as it settles when it is a promise. */
    public function resolve(mixed $value): void
    {
        if (!$this->locked) {
            $this->locked = true;
            $this->adopt($value);
        }
    }

    public function reject(Throwable $reason): void
    {
        if (!$this->locked) {
            $this->locked = true;
            $this->fail($reason);
        }
    }

    /**
     * @template TNext
     *
     * @param (callable(TValue): (TNext|Promise<TNext>))|null     $onFulfilled
     * @param (callable(\Throwable): (TNext|Promise<TNext>))|null $onRejected
     *
     * @return self<TNext>
     */
    #[\Override]
    public function then(?callable $onFulfilled = null, ?callable $onRejected = null): Promise
    {
        /** @var self<TNext> $next */
        $next = new self($this->tasks);
        $task = function () use ($onFulfilled, $onRejected, $next): void {
            try {
                if ($this->reason !== null) {
                    $this->rejectInto(next: $next, onRejected: $onRejected, reason: $this->reason);
                } else {
                    $next->resolve($onFulfilled === null ? $this->value : $onFulfilled($this->value));
                }
            } catch (Throwable $error) {
                $next->reject($error);
            }
        };

        if ($this->settled) {
            $this->tasks->defer($task);
        } else {
            $this->waiting[] = $task;
        }

        return $next;
    }

    /**
     * @param self<mixed>                          $next
     * @param (callable(\Throwable): mixed)|null   $onRejected
     */
    private function rejectInto(self $next, ?callable $onRejected, Throwable $reason): void
    {
        if ($onRejected === null) {
            $next->reject($reason);
        } else {
            $next->resolve($onRejected($reason));
        }
    }

    private function adopt(mixed $value): void
    {
        if ($value instanceof Promise) {
            $value->then(function (mixed $adopted): null {
                $this->adopt($adopted);

                return null;
            }, function (Throwable $reason): null {
                $this->fail($reason);

                return null;
            });

            return;
        }

        /** @var TValue $value whoever resolves the promise vouches for the type */
        $this->value = $value;
        $this->release();
    }

    private function fail(Throwable $reason): void
    {
        $this->reason = $reason;
        $this->release();
    }

    private function release(): void
    {
        $this->settled = true;

        foreach ($this->waiting as $task) {
            $this->tasks->defer($task);
        }

        $this->waiting = [];
    }
}
