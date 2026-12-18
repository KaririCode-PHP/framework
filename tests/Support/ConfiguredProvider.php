<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/** A provider whose constructor needs its configuration, as kariricode/cache's needs its registry. */
final readonly class ConfiguredProvider implements ServiceProvider
{
    public function __construct(public string $dsn) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance('dsn', $this->dsn);
    }

    #[\Override]
    public function boot(): void {}
}
