<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\Exception\NotFound;

/** ArrayContainer's answer to an unknown id, in the NotFound family as the contract asks. */
final class MissingService extends \RuntimeException implements NotFound
{
    public function __construct(string $id)
    {
        parent::__construct('No service is bound as ' . $id . '.');
    }
}
