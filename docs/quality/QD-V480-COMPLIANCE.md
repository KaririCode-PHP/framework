# QD-V480-COMPLIANCE: kariricode/framework

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `00e0ac97fd72fe86096128d5b3484b7fdf376c8c`
(2026-12-18), [run 50267547227](https://github.com/KaririCode-PHP/framework/actions/runs/50267547227), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.1.0, released from this revision.

**Status: PENDING CI** — every §29.1 check that applies ran and passed, but one example that needs ext-sodium and one test that needs a user other than root, which CI runs.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 114 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 223 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 72 file(s) in 69 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | arfa-core 54,369,194 (opcache) and 56,611,256 (jit) instructions per steady pass, the workload of [the cost of the ARFA core](../explanation/the-cost-of-the-arfa-core.md); framework-kernel 7,100,400 (opcache) and 5,582,346 (jit), 100 prebuilt requests through an `HttpKernel` with five middleware and a JSON response; framework-boot 18,146,400 (opcache) and 21,969,194 (jit), 100 boots from the cached package manifest with eight providers on a kariricode/dependency-injection Container; PHP 8.4.28, with `opcache.file_update_protection=0` (local run; ADR-020, ADR-021) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 318 tests, 8134 assertions; 1 skipped, which needs a user that cannot read a file of mode 000 (root reads it; CI runs it) | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 4 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 48 examples: 30 passed, 1 failed, 17 illustrative not run; the one that failed calls ext-sodium, which the local PHP build lacks (CI runs it) | CI |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file).

The lowest dependencies the constraints allow run in the Tests job of CI.
The four escaped mutants change nothing a caller can observe: `false`
instead of `true` as the marker of a stage name already seen, which
`isset()` reads the same; the `(int)` cast removed from the wall clock's
`Uu` digits, a numeric string PHP multiplies to the same integer; and seven
or nine random bytes instead of eight in the name of the package manifest's
temporary file, which stays unique either way.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request ([run 50267547227](https://github.com/KaririCode-PHP/framework/actions/runs/50267547227)), except the instruction counts, which need Valgrind and the PHP build of the baseline: `composer perf-cachegrind` repeats them locally (ADR-020, ADR-021).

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
