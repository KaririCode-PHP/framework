<?php

declare(strict_types=1);

namespace KaririCode\Framework\Tests\Support;

use KaririCode\Contract\DI\BindableContainer;

/**
 * A BindableContainer for the suites: factories receive the container,
 * singletons are kept, values are returned as given, and every call is
 * logged so a test can tell what was bound and resolved, and when.
 */
final class ArrayContainer implements BindableContainer
{
    /** @var list<string> */
    public private(set) array $log = [];

    /** @var array<string, array{\Closure(BindableContainer): mixed, bool}> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $values = [];

    #[\Override]
    public function get(string $id): mixed
    {
        $this->log[] = 'get ' . $id;

        if (array_key_exists($id, $this->values)) {
            return $this->values[$id];
        }

        if (!isset($this->factories[$id])) {
            throw new MissingService($id);
        }

        [$factory, $singleton] = $this->factories[$id];
        $service = $factory($this);

        if ($singleton) {
            $this->values[$id] = $service;
        }

        return $service;
    }

    #[\Override]
    public function has(string $id): bool
    {
        $this->log[] = 'has ' . $id;

        return array_key_exists($id, $this->values) || isset($this->factories[$id]);
    }

    /** Takes factories only: the suites never bind class names. */
    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $this->log[] = 'bind ' . $abstract . ($singleton ? ' (singleton)' : '');

        if (!$concrete instanceof \Closure) {
            throw new \LogicException('ArrayContainer binds closures only.');
        }

        unset($this->values[$abstract]);
        $this->factories[$abstract] = [$concrete, $singleton];
    }

    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->log[] = 'instance ' . $abstract;
        $this->values[$abstract] = $value;
    }
}
