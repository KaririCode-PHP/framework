<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/** A provider a package declares in composer.json, whose constructor takes only optional arguments; it binds "routes". */
final readonly class DiscoveredRouterProvider implements ServiceProvider
{
    /** @param list<string> $routes */
    public function __construct(private array $routes = ['/health']) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance('routes', $this->routes);
    }

    #[\Override]
    public function boot(): void {}
}
