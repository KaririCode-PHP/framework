# QD-V480-COMPLIANCE: kariricode/framework

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `8e0cb70141904b1b47013ce82ea4da3610ccc8c8`
(2026-12-18), [run 50304876475](https://github.com/KaririCode-PHP/framework/actions/runs/50304876475), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.2.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 130 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 241 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 80 file(s) in 53 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | arfa-core 54,416,136 (opcache) and 56,661,191 (jit) instructions per steady pass, the workload of [the cost of the ARFA core](../explanation/the-cost-of-the-arfa-core.md); framework-kernel 7,100,418 (opcache) and 5,582,328 (jit), 100 prebuilt requests through an `HttpKernel` with five middleware and a JSON response; framework-boot 18,300,831 (opcache) and 23,400,340 (jit), 100 boots from the cached package manifest with eight providers on a kariricode/dependency-injection Container; framework-integration 14,951,729 (opcache) and 13,002,097 (jit), 100 jobs through a `FlowJobHandler` and 100 commands through a `FlowCommand` over a one-stage flow, each run exported by a `FlowTelemetry`; PHP 8.4.28, with `opcache.file_update_protection=0` (local run, every lane measured again in one environment, below; ADR-020, ADR-021, ADR-022) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 333 tests, 9030 assertions; `tools/test-http.sh` runs them again on the kariricode/http 6.0.1 commit it pins | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 926 mutants, 4 escaped (equivalent, below) | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 50 examples: 34 passed, 0 failed, 16 illustrative not run (the Documentation examples job of the same run) | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file).

The same 333 tests pass on PHP 8.5.14 with the lowest dependencies the
constraints allow (9010 assertions; the Tests job of the same run), among
them kariricode/console 6.0.1, queue 6.0.0, observability 6.0.0,
contract 2.16.0 and exception 2.1.0.
The four escaped mutants change nothing a caller can observe: `false`
instead of `true` as the marker of a stage name already seen, which
`isset()` reads the same; the `(int)` cast removed from the wall clock's
`Uu` digits, a numeric string PHP multiplies to the same integer; and seven
or nine random bytes instead of eight in the name of the package manifest's
temporary file, which stays unique either way.

6.2.0 measures every lane again in one environment. On 6.1.0's own tree,
this environment counts framework-boot at 18,297,982 (opcache) and
23,396,921 (jit), not the 18,146,400 and 21,969,194 of the 6.1.0 record,
and arfa-core at 54,370,168 (opcache); with the three packages this
release installs for its suites, the same tree counts arfa-core at
54,428,194, so the larger autoloader, not the code, moves that lane by
0.11%. This revision is within 0.02% of 6.1.0's tree on framework-boot.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request ([run 50304876475](https://github.com/KaririCode-PHP/framework/actions/runs/50304876475)), except the instruction counts, which need Valgrind and the PHP build of the baseline: `composer perf-cachegrind` repeats them locally (ADR-020, ADR-021, ADR-022).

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
