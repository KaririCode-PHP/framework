<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

/**
 * A DPO of the suites: a final readonly class with a constructor only,
 * as KaririCode Specification §5.1 asks.
 */
final readonly class SignUp
{
    public function __construct(
        public string $email,
        public string $name,
    ) {}
}
