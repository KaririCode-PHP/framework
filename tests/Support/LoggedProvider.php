<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/**
 * A provider that writes "<short class> register" and "<short class> boot"
 * into a shared log and runs what the test gives it in each phase. The
 * subclasses exist because the application lists each provider class once.
 */
abstract class LoggedProvider implements ServiceProvider
{
    /**
     * @param \ArrayObject<int, string>                   $log
     * @param (\Closure(BindableContainer): void)|null    $onRegister
     * @param (\Closure(): void)|null                     $onBoot
     */
    final public function __construct(
        private readonly \ArrayObject $log,
        private readonly ?\Closure $onRegister = null,
        private readonly ?\Closure $onBoot = null,
    ) {}

    #[\Override]
    final public function register(BindableContainer $container): void
    {
        $this->log->append(self::name() . ' register');

        if ($this->onRegister !== null) {
            ($this->onRegister)($container);
        }
    }

    #[\Override]
    final public function boot(): void
    {
        $this->log->append(self::name() . ' boot');

        if ($this->onBoot !== null) {
            ($this->onBoot)();
        }
    }

    private static function name(): string
    {
        $parts = explode('\\', static::class);

        return end($parts);
    }
}
