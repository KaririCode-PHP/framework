<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Queue\Contract\Job;

/** A job of kariricode/queue whose handler runs the sign-up flow. */
final readonly class SendWelcome implements Job
{
    public function __construct(
        public string $email,
        public string $name,
    ) {}
}
