# QD-V460-COMPLIANCE: kariricode/framework

Quality record against KaririCode Specification 4.6.0 (§29.4), written from
measured runs: the CI run of pull request #18 at `07ac469` (2026-12-13),
[run 49062049164](https://github.com/KaririCode-PHP/framework/actions/runs/49062049164), on PHP 8.4.28 with KaririCode Devkit
1.8.0 (`kcode.phar`, SHA-256
`ceb1ad0875cf3ddeea85d073d5339d8b768903a0b3b40a8b9b3ce059338d025d`) and the
tools locked in `devkit.lock`. The component version is the next release
from this revision (4.4.0); the release adds only documentation to that
tree: the date in `CHANGELOG.md` and this record. The record it replaces
was measured before 4.2.0, without the ARFA core.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.6.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 63 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 135 methods within the §13 budgets of the Specification 4.6.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 39 file(s) in 65 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 230 tests, 3640 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 2 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (8 passed, 0 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 41 examples: 30 passed, 0 failed, 11 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file).

The same 230 tests pass on PHP 8.5.13 with the lowest dependencies the
constraints allow (the Tests job of the same run). The two escaped mutants
change nothing a caller can observe: `false` instead of `true` as the
marker of a stage name already seen, which `isset()` reads the same, and
the `(int)` cast removed from the wall clock's `Uu` digits, a numeric
string PHP multiplies to the same integer.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request ([run 49062049164](https://github.com/KaririCode-PHP/framework/actions/runs/49062049164)).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
