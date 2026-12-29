# ADR-004: Attribute-Driven Discovery

## Status

Withdrawn — V4.4.0 (deferred in V4.1.0; the 4.0.1 tarball's ADR-004 is not implemented). Providers stay listed in the entry script (ADR-013): the list is the one place that says what an application is made of, and discovery would look classes up by name, which ADR-003 rules out. An application that wants discovery can feed the list from kariricode/class-discovery itself.

## Date

2026-12-06

## Context

The tarball defined `#[AsProvider]`, `#[Component]` and `#[AsMiddleware]`
and described a `ComponentDiscoveryBootstrapper` that would find them
through kariricode/class-discovery. The bootstrapper did not exist; no
code read the attributes.

### Prior Art

- kariricode/class-discovery and its `ClassDiscoveryServiceProvider`.
- Symfony's autoconfiguration; Laravel's package discovery.

## Decision

- 4.1.0 ships no discovery attributes. Providers and middleware are
  listed explicitly: `Application::create(providers: [...])` and
  `HttpKernel::fromContainer(middleware: [...])`.
- Discovery returns as an option once it can be built and tested on
  kariricode/class-discovery, listing what it found in the BootReport.

## Consequences

### Positive

- What boots is what the entry script lists; nothing is found by a scan
  of the file system.

### Negative

- Large applications keep a provider list by hand.

## Alternatives Considered

- **Keep the attributes without the scanner:** declarations nothing reads
  suggest a feature that does not exist.

## References

- kariricode/class-discovery README; ADR-001.

## Amendment — 6.1.0 (2026-12-18)

Discovery returns from Composer metadata, not attributes: each package
declares its providers under `extra.kariricode.providers` of its
composer.json, and `PackageManifest` reads them from installed.json and
fails closed on one it cannot build (ADR-021). Attribute discovery stays
out, for the reasons above.

## Amendment — 2026-12-22

An application can now declare its services, not its providers, with
attributes: `DiscoveredContainer` of kariricode/dependency-injection 5.2 scans
the directories the entry script names, or reads the container compiled from
them. It is the line of the entry script that creates the container, so the
kernel does not change and still finds nothing by itself.
[How to declare services with attributes](../how-to/declare-services-with-attributes.md)
shows it.
