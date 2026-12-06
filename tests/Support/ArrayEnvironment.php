<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\Environment\EnvironmentResolver;

/** An EnvironmentResolver over an array, so the suites never touch the process environment. */
final readonly class ArrayEnvironment implements EnvironmentResolver
{
    /** @param array<string, string> $variables */
    public function __construct(private array $variables = []) {}

    #[\Override]
    public function get(string $name): ?string
    {
        return $this->variables[$name] ?? null;
    }

    #[\Override]
    public function has(string $name): bool
    {
        return isset($this->variables[$name]);
    }
}
