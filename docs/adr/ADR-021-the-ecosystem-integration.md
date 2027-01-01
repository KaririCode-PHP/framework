# ADR-021: The Ecosystem Integration: Discovery, Slots and Ports

## Status

Accepted — 6.1.0 (amends ADR-004 and ADR-007)

## Date

2026-12-18

## Context

The KaririCode ecosystem has 71 active repositories. Twenty-five
components ship a kariricode/contract `ServiceProvider`; eleven PSR-15
middleware live in six packages (http, observability, rate-limiter,
authenticator, tenancy, rest-api); kariricode/sanitizer, validator and
transformer implement the contract's `Sanitizer`, `Validator` and
`Transformer` ports. The kernel of 6.0.0 knows none of this, by design
(ADR-003, ADR-007): an application lists every provider by hand, orders
the middleware of several packages by its own reading of each README, and
wires the DPO gateway with closures. The starter application of
kariricode/examples spends 301 lines on its boot.

Thirteen packages carry their own `SystemClock`. kariricode/circuit-breaker
and kariricode/orm already read a PSR-20 `ClockInterface` from the
container when one is bound, and fall back to their own otherwise.

The reasons ADR-003 and ADR-007 gave still hold: the tarball's bridges
guessed other packages' classes with `class_exists()` and turned into
no-ops when they guessed wrong. Whatever integrates the ecosystem must
name only what the packages declare, type against the contract or the real
classes, and fail closed.

### Prior Art

- Laravel's package discovery: `extra.laravel.providers` in each
  package's composer.json, read from Composer's installed.json, with
  `dont-discover` in the application's.
- Composer's `extra` property, free for a package's own metadata, and
  `vendor/composer/installed.json`, which lists every installed package
  with its metadata.
- PSR-15, which leaves the order of middleware to whoever composes them;
  RFC 9457 (problem details); WHATWG Fetch §3.2 (the CORS protocol), whose
  response headers a browser needs on error responses too; OWASP ASVS 5.0
  V6.3.1 (credential stuffing and brute force).

## Decision

- **Discovery from Composer metadata.** A package declares its providers
  under `extra.kariricode.providers` of its composer.json, the
  application its own in its composer.json. `Core\Discovery\PackageManifest`
  reads them from installed.json (Composer 2's object and Composer 1's
  list) and from the application's composer.json, following
  `config.vendor-dir`. A package's providers come after those of the
  packages it requires, the application's last; `extra.kariricode.dont-discover`
  in the application's composer.json keeps the named packages out, or every
  package with `"*"`.
- **Fail closed.** A Composer file that is missing, unreadable, not JSON or
  not Composer's layout is 9305; a declared provider that does not exist,
  is no `ServiceProvider`, needs constructor arguments nobody passed, or is
  no class name is 9306; a cache file that cannot be written is 9307.
  Nothing is skipped. `providers()` builds each declared class by
  reflection with no argument, and an instance the application passes
  takes the place of its class: that is how a provider gets its
  configuration.
- **A cache that cannot go stale.** `cached()` keeps the manifest in a
  JSON file with the size and modification time of both Composer files,
  and reads them again when either changes. JSON rather than generated
  PHP: no code is generated from package metadata, and with
  `opcache.validate_timestamps=0` a rewritten PHP file would keep serving
  its old copy.
- **Middleware slots.** `Core\Http\MiddlewareSlot` names twelve places of
  the HTTP pipeline in the order a request crosses them, from the request
  id to the application's own middleware; `Core\Http\MiddlewareStack`
  collects container ids by slot and gives them back in that order, and
  refuses one listed twice (9323). `HttpKernel::fromContainer()` takes a
  stack as well as a list.
- **The DPO gateway through the ports.** `Preparation::through()` builds
  the gateway from the contract's `Sanitizer`, `Validator` and optional
  `Transformer`, which the processor family implements.
- **One clock.** `boot()` binds a PSR-20 `ClockInterface` reading the
  system clock unless the container holds one.
- **A boot lane.** Under PHP-FPM every request boots, so a lane,
  `framework-boot`, counts a boot from the cached manifest with eight
  providers (§13.4, E-078).
- **Next.** 6.2.0 and later add an `Integration` namespace with adapters
  for the components (the HTTP stack, the runtime, the console and queue
  kernels, the edges of gRPC, GraphQL, WebSocket and SSE, the export of
  boot reports and runs to kariricode/observability), each typed against
  the released package, tested against it in CI and kept out of other
  majors by `conflict`. The components declare their providers in their
  next releases.

## Consequences

### Positive

- An application boots what it installs; its composer.json and the
  configured instances it passes are the whole list.
- The middleware of several packages compose in one order whoever adds
  them, and the reasons for the order are written down once.
- The processor family plugs into ARFA's gateway without closures.
- Every provider that reads the container's clock shares one, and a test
  freezes them all.

### Negative

- A discovered provider needs a constructor without arguments; one that
  needs configuration must be passed in, or its package kept out.
- Under PHP-FPM a boot stats two files and reads the application's
  composer.json and the cache; the `framework-boot` lane keeps that cost
  in view.
- Until the components declare their providers, an application lists
  them as before, or declares them in its own composer.json.

## Alternatives Considered

- **Attribute discovery over kariricode/class-discovery** (ADR-004):
  scanning classes costs more at boot and reads code instead of metadata
  its package published; rejected again.
- **A catalogue of package names and provider classes in the kernel**:
  the kernel would name classes of other packages and change with their
  releases, as the tarball did (ADR-003); rejected.
- **Generated PHP for the cache**: faster to read under OPcache, but code
  generated from metadata, and stale under
  `opcache.validate_timestamps=0`; rejected.
- **New packages in the reserved repositories** (core, middlewares,
  protocol-gateway): they would split what the kernel already owns;
  revisited if the integrations outgrow the kernel.

## References

- KaririCode Specification 4.8.1 §13.4, §29.1, §31; errata E-047, E-076,
  E-078.
- ADR-001; ADR-003; ADR-004; ADR-006; ADR-007; ADR-015.
- Composer, "The composer.json schema", `extra`:
  https://getcomposer.org/doc/04-schema.md#extra
- Laravel, "Package Discovery":
  https://laravel.com/docs/packages#package-discovery
- PHP-FIG, PSR-15 and PSR-20; IETF RFC 9457; WHATWG Fetch §3.2; OWASP ASVS
  5.0 V6.3.1.

## Amendment — 6.7.0 (2027-01-01): the stamp is a hash, and the ports are tested with their packages

- **The cache file compares the content.** A deployment that sets one time on every file, and
  keeps the cache file of the version before, booted with the providers of that version when the
  new list had the same length. `cached()` now keeps a hash (XXH128) of each Composer file. Their
  time no longer counts, so a cache file built with a read-only image is good on every host.
- **What it costs.** With 120 installed packages, whose installed.json has 366 KB, `cached()`
  takes 84 µs where it took 48; reading the manifest without a cache takes 1.2 ms (PHP 8.4.29,
  OPcache, median). The lane `framework-boot`, whose installed.json is small, counts 6.4% more
  instructions; its baseline is measured again with the next release.
- **The suggested packages are development dependencies.** `SuggestedPackagesTest` runs
  `Preparation::through()` with the processors of kariricode/sanitizer, validator and transformer,
  and `Flow::runAsync()` on kariricode/async. The README examples of both run with them too. The
  kernel still requires none of the four.
