<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\Async\Promise;
use Throwable;

/**
 * How a promise settled, recorded by its handlers so a suite can assert on
 * it after the TaskQueue ran: still pending, fulfilled with a value, or
 * rejected with a reason.
 */
final class Outcome
{
    public bool $settled = false;

    public mixed $value = null;

    public ?Throwable $reason = null;

    /**
     * @template T
     *
     * @param Promise<T> $promise
     */
    public static function of(Promise $promise): self
    {
        $outcome = new self();
        $promise->then(
            static function (mixed $value) use ($outcome): null {
                $outcome->settled = true;
                $outcome->value = $value;

                return null;
            },
            static function (Throwable $reason) use ($outcome): null {
                $outcome->settled = true;
                $outcome->reason = $reason;

                return null;
            },
        );

        return $outcome;
    }
}
