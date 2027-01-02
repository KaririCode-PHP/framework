<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

final readonly class PayloadRecord
{
    /** @param array<array-key, mixed> $fields */
    public function __construct(public array $fields) {}
}
