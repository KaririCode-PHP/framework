# QD-V4110-COMPLIANCE: kariricode/framework

Quality record of version 6.6.1 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-29 on revision [`50b07ae24`](https://github.com/KaririCode-PHP/framework/commit/50b07ae2411256ae619475cc51d621842a2525dc),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 145 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 273 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 88 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | arfa-core: 53,299,123 opcache (-1.09%), 55,495,054 jit (-0.99%); framework-kernel: 6,949,528 opcache (-3.63%), 5,472,335 jit (-2.87%); framework-boot: 17,860,221 opcache (-3.16%), 17,864,686 jit (-23.90%); framework-integration: 31,183,797 opcache (-2.85%), 27,540,843 jit (-2.22%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 396 tests, 10,328 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.88% (818 of 819), domain 100.00% (567 of 567); branches: 98.06% (709 of 723), domain 98.55% (543 of 551); counted on a copy of `src/` in which the 16 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 99%, 1,016 mutants, 4 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 43 tests, 8,974 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 132 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 121 run, 19 illustrative | pass |

## Reproduction

[CI run 52516459210](https://github.com/KaririCode-PHP/framework/actions/runs/52516459210) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`. Xdebug 3.4.5 had one correction there, a bounds check that it lacks when a generator resumes and without which it can end the process.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## End to end

Added on 2027-01-01, for the version after 6.6.1. The suites run in memory; this run boots an application
outside the repository, installed with Composer from the released packages and this source: framework,
contract 2.17.4, exception 3.0.1, dependency-injection 5.4.1, runtime 6.3.0, tenancy 5.3.0, circuit-breaker
5.3.0, error-handling 2.3.0, observability 7.1.0, http 6.3.0, router 6.1.0 and configurator 7.1.0, on PHP
8.4.29. kariricode/runtime served `HttpKernel` with its PHP-FPM driver under PHP's built-in server.

| Check | Result |
|---|---|
| Boot | `PackageManifest::cached()` listed the five providers that the packages declare and the application's, and took the two instances that the application configured; the boot report held the six in that order; tenancy had put `tenancy.tenant` into the runtime's sandbox |
| `GET /status` with a tenant | 200 with the tenant's name, the environment and an `X-Request-ID`; behind a trusted proxy, the address, scheme and host of `Forwarded` |
| `GET /status` without a tenant, and with an unknown one | tenancy's problem documents, 400 (TN_9201) and 404 (TN_9202) |
| An unknown route | the router's problem document, 404 |
| A handler that throws, and one that raises a PHP warning | the runtime's generic 500 for both; the net reported each once, under the request's ID, as `LogicException` and `ErrorException` |
| Two failures behind a circuit breaker | the third call refused without reaching the service |
| `POST /orders` through a `FlowHandler` | 201 with the total for a valid order, 422 with the field for an invalid one |
| A CORS preflight | 204 from the CORS middleware, without a tenant |
| `APP_ENV` | unset gave production, `staging` staging; `prod` and an empty value stopped the boot with 9303 |

FrankenPHP, RoadRunner and Swoole were not part of it. The run found two class names in
[the runtime guide](../how-to/serve-with-kariricode-runtime.md) that the packages had moved; the guide has the present ones.

## Not automated

An independent reviewer decided these gates on 2026-12-29, on revision
`c6a0e78acb6a9c47e789c942aaf9fc0e62eda980`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | This review read the README, SECURITY.md, the changelog of 6.6.1 and every other document that this version changes, and compared them with the code. It ran the first example of the README as a reader would, and checked by program the 33 rows of the table of errors, 48 methods that the README names and 302 links. It had these texts corrected: the upgrade notes name the optional packages that need a new major version first, and say how to notice that Composer kept 6.5.0; they name every place where a refusal now changes the exit code of a command; the notes on 6.3.0 name the right version of kariricode/exception; and three methods document that they pass on a refusal as it was thrown. |
| G3: a manual review for P0 issues | Accepted, no P0 | No critical defect. Without comments and white space, 87 of the 88 files under src are the same as in 6.6.0; only PackageManifest::cached() behaves differently. This review gave both versions 39 contents of the cache file, the file cut short at each of its 109 bytes, and 1,273 files with one changed byte: 6.6.1 builds the cache again in the eight forms that 6.6.0 took for an application without packages. Eight processes that read and rebuilt one cache, while the list of packages changed 2,053 times, made 400,677 calls without a wrong answer. The new test fails without the correction. |
| G4: the declared levels have evidence | Accepted | The declared levels, ARFA 1.3 level 1 and ASVS 5.0 level 2, are the same in composer.json, the README, SPEC-001 and SECURITY.md. Every test that SECURITY.md names exists and passes, and the messages of all exception classes hold names and types, no value and no path. The statements on the supply chain agree with the locks, the workflow and the nine signed tags of version 6. This review had SECURITY.md completed: each test stands beside the requirement it serves, each runtime dependency has its reason, and the cache of the package list has its control and its remaining risk. |

The decision covers the commits after that revision as well: they add 30 corrections of documents in the reviewer's own words and this record,
and change nothing else.

This review ran on Linux with PHP 8.4.21 and without a network. It did not repeat the full suites, the static analysis of the whole library, mutation testing or the instruction count, which run in CI, and it did not serve requests under FrankenPHP, RoadRunner or Swoole. The ranges in composer.json were tried with Composer on the metadata of the published versions: none of 21 earlier versions of the six packages that 6.6.1 excludes could be installed with 6.6.0 either. The cache of the package list compares the size and the modification time of two files, so a change that keeps both goes unnoticed, as in earlier versions. That point and five smaller ones are kept in a public issue.
