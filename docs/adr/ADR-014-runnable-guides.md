# ADR-014: Guides Whose Examples Run, With the Container They Need

## Status

Accepted — Unreleased (amends the `require-dev` bullet of ADR-011)

## Date

2026-12-11

## Context

The documentation had a README, a specification and decision records: what
the kernel is and why, but no path for a reader who comes to learn it or to
get one task done. KaririCode Specification 4.5.0 §17.2 asks for the kinds
of document Diátaxis names, and §17.3 asks that every PHP example of the
README and of `docs/` run, after the package's autoloader, as
`kcode docs:examples:run` (Devkit 1.6.0) checks. Measured on this
revision, the README's seven examples ran one: the others needed
`$application` from an earlier block, classes they did not import, or
components this package does not install (kariricode/configurator, http,
runtime, tenancy).

An example of the kernel boots an application, and an application needs a
container. The package requires none, by design (ADR-003), and its
`require-dev` held only nyholm/psr7 (ADR-011), so an example could boot only
on a container it defined itself or on the suites' `ArrayContainer`, neither
of which a reader would use.

### Prior Art

- KaririCode Specification 4.5.0 §17.2 (tutorial, how-to guide, reference,
  explanation) and §17.3 (examples run; `// illustrative` for fragments).
- Daniele Procida, Diátaxis.
- kariricode/parser, whose guides follow the same layout.

## Decision

- Guides live in `docs/tutorials/`, `docs/how-to/` and `docs/explanation/`,
  indexed in `docs/README.md`; the reference is the docblocks of `src/`.
- Every PHP example in them and in the README is a complete program that
  asserts what the text says it does. An example that needs a package this
  one does not install, or that is not a program (a PHPUnit test case, a
  file of an application), opens with `// illustrative` and the reason.
- `require-dev` adds kariricode/dependency-injection ^4.0, the container the
  examples boot, next to nyholm/psr7. It is no QA tool and no runtime
  dependency: ADR-003's `require` is unchanged, and the toolchain still
  comes from `devkit.php`.
- The README's *Usage* is the smallest application that runs; the
  production composition root it showed (configurator, http, runtime,
  tenancy) moves to the how-to guide on kariricode/runtime.
- CI runs `kcode docs:examples:run` on every push and pull request, in a
  job that pins Devkit 1.6.0, the first release with the command, by
  version and SHA-256. The gates keep the Devkit of ADR-011.

## Consequences

### Positive

- A reader can paste any runnable example into a project with the same three
  packages and get what the text promises; a change that breaks one fails
  `kcode docs:examples:run`, and with it CI.
- The guides document the boot, the environment and the HTTP kernel with the
  container applications use, not a stand-in.

### Negative

- The lock holds three more development packages
  (kariricode/dependency-injection, psr/container, psr/event-dispatcher),
  which `composer audit` covers like the rest.
- The examples that need the other components cannot run here; they are
  marked, and the guides keep them out of the runnable path.
- Until the gates move to Devkit 1.6.0, CI installs two Devkit releases:
  1.3.1 for the gates and 1.6.0 for the examples.

## Alternatives Considered

| Alternative | Reason not selected |
| --- | --- |
| A container defined in `tests/Documentation/prelude.php` | Examples would run against an object a reader does not have; pasted into a project, they would fail |
| The suites' `ArrayContainer` | The same, and it couples the documentation to test support |
| Require every component the README names | Pulls the ecosystem into development for one example, against the spirit of ADR-003 |
| Mark every example illustrative | The documentation would promise what nothing checks |

## References

- KaririCode Specification 4.5.0 §17; ADR-003; ADR-011.
- D. Procida, [Diátaxis](https://diataxis.fr/).
