<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/** A provider a package declares in composer.json, built with no argument; it binds "store". */
final class DiscoveredCacheProvider implements ServiceProvider
{
    public int $boots = 0;

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance('store', 'memory');
    }

    #[\Override]
    public function boot(): void
    {
        ++$this->boots;
    }
}
