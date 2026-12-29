# Contributing to KaririCode Framework

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification 4.11.0**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit): the `kcode`
  release that `.github/workflows/ci.yml` pins by version and SHA-256; pcov or Xdebug for mutation
  testing

There is no QA tool in `require-dev`, no Docker and no Makefile: kcode
installs the toolchain pinned in `devkit.php` into `.kcode/` and runs it
with the configs committed at the root (ADR-011). `require-dev` holds
kariricode/console, graphql, grpc, observability, queue and websocket, which
the adapters serve, kariricode/http, which the suites build messages with, and
kariricode/dependency-injection, the container the guides' examples boot
(ADR-014).

```bash
git clone https://github.com/KaririCode-PHP/framework.git
cd framework
composer install     # the runtime and the development packages, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, the fail-closed tests
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, notices, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict and PHPUnit rules, cognitive complexity ≤ 15, `src` and `tests` | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` (`kcode complexity`) | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 80 |
| Security | `composer security` (`kcode secret:scan`, `kcode test --group=fail-closed`) | valid manifest and lock, no advisories in either lock, no secrets, the fail-closed tests OK |
| SBOM | `composer sbom` (`kcode sbom`) | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in a record of [docs/quality](docs/quality). The `fail-closed` group
(`kcode test --group=fail-closed`) holds the cases of SPEC-001 §9.1.

## Code Standards

1. `declare(strict_types=1)` in every file; one class, interface, enum or
   trait per file.
2. Concrete classes are `final`; the application, the kernel, its layers
   and the values are `final readonly`.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no getters without logic
   (public readonly properties instead), no Manager/Helper/Util names, no
   duck typing (`method_exists()` and its kin) and nothing looked up by
   class name (`class_exists()` and its kin), no `object` parameters.
4. No shared mutable state (Specification 4.11.0 §12): the only mutable state is
   the registration window's flag, and the conformance suite lists it.
5. The kernel depends on kariricode/contract, kariricode/exception and
   PSR-7/PSR-15 only. It declares no contract for components (ADR-003,
   ADR-005) and integrates with no component directly (ADR-007).
6. Every exception carries a code from block FW 9300–9399, implements
   `Exception\FrameworkException` and belongs to one kariricode/contract
   family through its kariricode/exception base (ADR-012); `src` throws no
   SPL exception, and messages never contain rejected values, paths or
   nested messages.
7. Patterns anchor with `\A` and `\z`; comparisons are strict.
8. Calls with three or more arguments name them (Specification 4.11.0 §30);
   methods take at most four parameters.

### Documentation

- Every type has a docblock with its role, preconditions, thread safety,
  side effects, an example and references (Specification 4.11.0 §17).
- No tautological docs ("Gets the…", "Represents a…") and no
  `{@inheritDoc}`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test, and the defect is reproduced on the previous code first.
- The suites run in memory: a container double (`tests/Support`) and
  kariricode/http messages.
- Changes to the boot or the kernel are also run with
  kariricode/dependency-injection and real component providers, served by
  kariricode/runtime, before release; the result goes in the newest record of
  `docs/quality`.
- Build exceptions inside a test, not in a data provider, so coverage and
  mutation testing attribute them to it.

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR named
`ADR-NNN-title.md` with the sections Status, Date, Context (with Prior
Art), Decision, Consequences (Positive, Negative), Alternatives Considered
and References.

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs and SPEC sections your change touches.
