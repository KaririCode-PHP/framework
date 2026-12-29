# QD-V480-COMPLIANCE: kariricode/framework

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `1c96207dd907a99176b5744187fb55f14d71fb1e`
(2026-12-23), [run 51216346252](https://github.com/KaririCode-PHP/framework/actions/runs/51216346252), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.5.0; its release adds only documentation to that revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 145 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 272 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 88 file(s) in 78 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | arfa-core 54,765,285 (opcache, −0.03%) and 57,040,672 (jit, −0.03%) instructions per steady pass, the workload of [the cost of the ARFA core](../explanation/the-cost-of-the-arfa-core.md); framework-kernel 7,452,562 (opcache, +0.01%) and 5,850,772 (jit, +0.01%), 100 prebuilt requests through an `HttpKernel` with five middleware and a JSON response; framework-boot 19,082,727 (opcache, −0.01%) and 24,205,554 (jit, 0.00%), 100 boots from the cached package manifest with eight providers on a kariricode/dependency-injection Container; framework-integration 33,261,313 (opcache, 0.00%) and 29,423,990 (jit, 0.00%), 100 jobs through a `FlowJobHandler`, 100 commands through a `FlowCommand`, 100 gRPC calls through a `FlowService` and 100 WebSocket messages through a `FlowMessageHandler` over a one-stage flow, each run exported by a `FlowTelemetry`; PHP 8.4.28, with `opcache.file_update_protection=0` (local run; the percentages are against v6.4.0, below; ADR-020, ADR-021, ADR-022, ADR-023) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 379 tests, 10245 assertions; `tools/test-http.sh` runs them again on the kariricode/http commit it pins (10249 assertions) | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 99%, mutation code coverage 100%, 989 mutants, 4 escaped (equivalent, below) | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 55 examples: 36 passed, 0 failed, 19 illustrative not run (the Documentation examples job of the same run) | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` suppresses `NoInterfaceProperties` (see the file).

The same 379 tests pass on PHP 8.5.14 with the lowest dependencies the
constraints allow (10225 assertions; the Tests job of the same run), among
them kariricode/exception 2.1.0, contract 2.16.0, console 6.0.1,
observability 6.0.0, grpc 6.0.0, graphql 6.0.1 and websocket 6.0.0. They also
pass with kariricode/console 7.0.0 and observability 7.0.0 in a local run
(PHP 8.4.28; the test that needs a user other than root is skipped), with
PHPStan and Psalm: the lock CI installs has 6.1.0 of both.
The four escaped mutants change nothing a caller can observe: `false`
instead of `true` as the marker of a stage name already seen, which
`isset()` reads the same; the `(int)` cast removed from the wall clock's
`Uu` digits, a numeric string PHP multiplies to the same integer; and seven
or nine random bytes instead of eight in the name of the package manifest's
temporary file, which stays unique either way.

v6.4.0 and this revision were measured on one build of PHP 8.4.28, on which
v6.4.0 itself counts 0.6 to 5.4% above the committed baseline, written on
another build. No lane throws from a stage, the only path 6.5.0 changes: they
say that a run without a refusal costs the same.

## Reproduction

CI repeats every row above on each push to `main` and on each pull request ([run 51216346252](https://github.com/KaririCode-PHP/framework/actions/runs/51216346252)), except the instruction counts, which need Valgrind and the PHP build of the baseline: `composer perf-cachegrind` repeats them locally (ADR-020, ADR-021, ADR-022, ADR-023).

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
