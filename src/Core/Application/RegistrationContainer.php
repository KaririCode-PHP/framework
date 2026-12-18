<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\Application;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Framework\Exception\ConfigurationException;
use KaririCode\Framework\Exception\ResolvedWhileRegisteringException;

// ── Application: RegistrationContainer ───────────────────────────────
// The container as providers see it while they register.
// ─────────────────────────────────────────────────────────────────────

/**
 * Hands the application's container to each provider's register() with
 * one rule enforced: services can be bound, but not resolved, until
 * every provider has registered. A get() in that window would build a
 * service from whichever bindings happen to exist, so a provider listed
 * earlier could never see the bindings of one listed later; it throws
 * ConfigurationException 9311 instead. Once Application::boot() closes
 * the window, every call goes straight to the container, so factories
 * that captured this object during register() work afterwards.
 *
 * Preconditions: created by Application::boot() and closed by it.
 *
 * Thread-safety: the window is open only during boot(), before the
 * application serves; the open flag is the class's only state.
 *
 * Side effects: bind() and instance() write to the wrapped container.
 *
 * Example:
 *
 *     $registration = new RegistrationContainer($container);
 *     $provider->register($registration); // get() throws 9311 here
 *     $registration->close();             // get() resolves from here on
 *
 * References: ADR-001; kariricode/contract BindableContainer ("bind
 * while providers register; resolve during boot() or later").
 *
 * @internal
 */
final class RegistrationContainer implements BindableContainer
{
    private bool $open = true;

    public function __construct(private readonly BindableContainer $container) {}

    /** @throws ConfigurationException 9311 while providers are registering */
    #[\Override]
    public function get(string $id): mixed
    {
        if ($this->open) {
            throw ResolvedWhileRegisteringException::service($id);
        }

        return $this->container->get($id);
    }

    #[\Override]
    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $this->container->bind(abstract: $abstract, concrete: $concrete, singleton: $singleton);
    }

    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->container->instance($abstract, $value);
    }

    /** Ends the registration window: get() resolves from now on. */
    public function close(): void
    {
        $this->open = false;
    }
}
