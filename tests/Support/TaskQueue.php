<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use Closure;

/**
 * The smallest event loop a promise needs: tasks run in the order they
 * were deferred, when the suite calls run(), the ones they defer included.
 */
final class TaskQueue
{
    /** @var list<Closure(): void> */
    private array $tasks = [];

    /** @param Closure(): void $task */
    public function defer(Closure $task): void
    {
        $this->tasks[] = $task;
    }

    /** Runs every task until none is left, and answers how many ran. */
    public function run(): int
    {
        $ran = 0;

        while ($this->tasks !== []) {
            $task = array_shift($this->tasks);
            $task();
            ++$ran;
        }

        return $ran;
    }
}
