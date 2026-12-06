# ADR-011: Quality Gates Through KaririCode Devkit

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball required PHPUnit in `require-dev` and had no lock, no static
analysis, no mutation testing and no CI. The KaririCode libraries run their
gates through KaririCode Devkit (`kcode`), with no QA tool in
`require-dev`, no Docker and no Makefile.

### Prior Art

- kariricode/devkit 1.3.1; the processing family, tenancy and nosql.

## Decision

- `devkit.php` pins PHPUnit 11.5.56, PHPStan 2.3.7 with the strict,
  PHPUnit and cognitive-complexity rules, Psalm 6.19.1, PHP-CS-Fixer
  3.95.27 and Infection 0.35.10; `kcode init` installs them into
  `.kcode/` and runs them with the configs at the root.
- `require-dev` holds nyholm/psr7, the PSR-7 implementation the suites
  build messages with.
- `composer check` runs style, PHPStan max, Psalm 1, `kcode complexity`,
  the unit, integration and conformance suites and mutation testing;
  `composer security` and `composer sbom` complete the gates. CI pins kcode
  by version and SHA-256 and every action by commit SHA, runs the gates on
  PHP 8.4 and the suites on PHP 8.5 with the lowest dependencies.
- Psalm's `NoInterfaceProperties` is suppressed: Psalm 6.19 does not model
  PHP 8.4 interface properties (`FrameworkException::$errorCode`); PHP and
  PHPStan check them.

## Consequences

### Positive

- The same gates and toolchain as the other libraries.

### Negative

- Contributors install kcode once.

## Alternatives Considered

- **Tools in `require-dev`:** the toolchain's dependencies would resolve
  together with the package's.

## References

- kariricode/devkit README; Spec V4.3.3 §29, §32.
