# Why the boot has two phases

An application is assembled from providers that depend on each other's
services: the tenancy provider needs the runtime's request sandbox, a router
needs the handlers other providers bind. This page explains why the kernel
boots them in two separate phases, why it enforces the rule between the two
instead of documenting it, and what happens when a provider fails. The decision
record is [ADR-001](../adr/ADR-001-two-phase-boot.md).

## The problem: order as a hidden dependency graph

Suppose each provider configured its services and used the others' in one
step. A provider could then only use services of the providers listed before
it, and the list of providers would become a dependency graph written as a
sequence: move one entry and something breaks, far from the change, at the
first request that needs it. With a dozen components, nobody can keep that
order right by reading the list.

## Two phases

The kernel splits each provider's work in two, and runs each phase over the
whole list before the next begins:

```text
boot()
 ├─ register()  provider 1, provider 2, …, provider n    bind only: say how to build
 └─ boot()      provider 1, provider 2, …, provider n    resolve and wire: every binding exists
```

In `register()`, a provider only tells the container how to build its
services: a factory, a class, a value. Nothing is built. In `boot()`, every
provider has registered, so any service of any provider can be resolved,
whatever the order of the list. A factory registered in the first phase runs
whenever its service is first resolved, after the registrations, so it may
resolve the services it needs too.

The order of the list still decides the order of the calls within a phase,
which matters only for side effects such as the order of listeners; it no
longer decides what a provider can see.

## A rule the kernel enforces

The two phases are not new: Laravel's service providers have `register()` and
`boot()`, and kariricode/contract's `ServiceProvider` adopts the same life
cycle. In Laravel the rule is documentation: `register()` should only bind,
because a service of a provider that has not registered yet may be used
otherwise, but the provider receives the container itself, and a call that
resolves during registration works or not depending on what happens to be
registered already. The 4.0.1 line of this package documented the rule and did
not enforce it either.

Here, `register()` receives a `RegistrationContainer`, which passes `bind()`,
`instance()` and `has()` to the real container and refuses `get()` with
ResolvedWhileRegisteringException 9311 until every provider has registered. A provider
that breaks the rule fails on every run, in development, with the name of the
service it resolved, instead of working by luck in one order and failing in
another. Once the registration window closes, the same object passes `get()`
through, so a factory that kept it works afterwards.

## Failures stop the boot

A provider that throws stops the boot: RegistrationFailedException 9312 while
registering, BootFailedException 9313 while booting, with the provider's exception kept as the
previous one, and no later provider runs. The application does not start half
configured, without the services of the provider that failed.

The container records the boot: the first thing `boot()` does is bind the
application under its class, and a container that already has one refuses to
boot again (9310). A failed boot can therefore not be retried on the same
container, which would hold the bindings of the providers that registered
before the failure and run their `register()` a second time. A retry starts
from a new container, as a new process does.

## What the boot leaves behind

When it succeeds, `boot()` has bound three things under their classes: the
`Application`, its `Environment` and a `BootReport` with the environment, the
classes of the providers in the order they booted and the time the boot took.
After that, the container is only read: on a runtime that keeps the process,
every request uses the services the boot configured.

## Deferred providers belong to the container

Some containers can register a provider only when one of its services is first
needed. That is the container's knowledge of its own bindings, so the kernel
leaves it there: kariricode/dependency-injection's `DeferredProvider`, added
with `addProvider()`, registers and boots on first use, and the kernel's own
list stays eager ([ADR-002](../adr/ADR-002-deferred-providers.md)).

## Further reading

- [Write a service provider](../how-to/write-a-service-provider.md): the
  rules in practice, with the errors.
- kariricode/contract's `ServiceProvider` and `BindableContainer`: the life
  cycle every component's provider follows.
- Mark Seemann, *Composition Root* (2011): why an application is assembled in
  one place, at its entry point.
- Laravel, [Service Providers](https://laravel.com/docs/providers): the same
  two phases, as a convention.
