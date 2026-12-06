# ADR-004: Attribute-Driven Discovery

## Status

Deferred — V4.1.0 (the 4.0.1 tarball's ADR-004 is not implemented)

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
