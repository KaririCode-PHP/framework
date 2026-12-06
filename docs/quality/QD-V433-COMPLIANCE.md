# QD-V433-COMPLIANCE: kariricode/framework 4.1.0

- **Status: PASS** (automated gates)
- **Date:** 2026-12-06
- **Component:** kariricode/framework 4.1.0; kariricode/contract ^2.12 (2.12.1 locked), kariricode/exception ^2.0.3 (2.0.3 locked), psr/http-message ^2.0, psr/http-server-handler ^1.0, psr/http-server-middleware ^1.0; kariricode/dependency-injection, runtime, http, dotenv and configurator suggested
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally (§1) and in CI: run
[47682069273](https://github.com/KaririCode-PHP/framework/actions/runs/47682069273)
passed the gates on PHP 8.4.28 and the three suites on PHP 8.5.13 with
the lowest dependencies Composer resolved there (kariricode/contract
2.12.0, kariricode/exception 2.0.2, nyholm/psr7 1.8.2, psr/http-factory
1.0.2), at `1ca8547`. The status turns FAIL if a gate fails. PASS covers
the automated gates (G1, G4, G5, G6); G3 needs a second reviewer (§9). No score is
assigned (E-006). This is the first quality record of the package: the
4.0.1 tarball it replaces had PHPUnit in `require-dev`, no lock, no
static analysis, no mutation testing and no CI, and a QD-V40 record whose
claims described the code this release withdraws.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-12-06 (§3).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 109 tests: unit 73, integration 4 (an application assembled as an entry script assembles one: environment from a resolver, providers binding a handler and middleware by id, the kernel built from the container serving PSR-7 requests; cross-provider resolution in `boot()`; an APP_ENV typo; a provider resolving while registering), conformance 32; the `fail-closed` group holds 35 of them | pass |
| Conformance | `composer test-conformance` | all pass | 32 tests: `ArfaConformanceTest` 29 (27 rules and 2 documentation checks, §4), `CodeBlockRegistryTest` 3 | pass |
| PHPStan | `composer phpstan` | level max on `src` and `tests`, strict and PHPUnit rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; `#[\Override]` required; `NoInterfaceProperties` suppressed in `psalm.xml` (tool limitation, ADR-011); no `@psalm-suppress` in `src` | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 25 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 41 methods; no accepted breach (empty baseline) | pass |
| Mutation | `composer mutation` | MSI ≥ 80 and covered-code MSI ≥ 80 (§19.4) | 162 mutants, all killed; MSI 100 %, covered-code MSI 100 %; mutation code coverage 100 % (§8) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the lock or in `.kcode/composer.lock`; `kcode secret:scan` 0 findings (self-test ok) | pass |

Line coverage of `src` by the unit and integration suites is 100 % (140
of 140 lines, 41 of 41 methods; PCOV); §29.1 sets no coverage budget,
mutation testing is the gate (§8).

`composer sbom` (`kcode sbom`) writes a CycloneDX 1.5 document; the one
CI keeps as a build artifact lists 5 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
psr/http-message 2.0, psr/http-server-handler 1.0.2,
psr/http-server-middleware 1.0.2) and 114 development components (the
toolchain `kcode init` installed, nyholm/psr7 1.8.3, psr/http-factory
1.1.0).

The unit and integration suites also pass with the lowest versions the
constraints allow: kariricode/contract 2.12.0, kariricode/exception
2.0.2, psr/http-server-handler and psr/http-server-middleware 1.0.2,
nyholm/psr7 1.8.2 and psr/http-factory 1.0.2 (77 tests).

## 2. End-to-End Verification

The suites run in memory (CONTRIBUTING.md). The kernel was also run, on
2026-12-06, in an application outside the repository built from the real
packages: kariricode/dependency-injection's `Core\Container` as the
container, the providers of kariricode/tenancy, kariricode/runtime and
kariricode/circuit-breaker plus the application's own, kariricode/http's
`RouterRequestHandler` over kariricode/router 4.1.0, http's
`CorsMiddleware`, tenancy's `TenantMiddleware`, configurator's
`SystemEnvironmentResolver`, nyholm/psr7 and nyholm/psr7-server; PHP
8.4.28.

| Check | Result |
|---|---|
| Boot | the four providers registered and booted on the DI container; none resolved a service while registering; the BootReport listed them in order and was bound |
| Two phases across providers | tenancy, listed before runtime, registered its adapter in the runtime's `RequestSandbox` during its `boot()` (the sandbox listed `tenancy.tenant`) |
| Requests through the kernel, in process | `/status` with a known tenant answered 200 with the tenant's name and the environment; without the header, tenancy's 400 problem document; with an unknown tenant, its 404; an unknown route, the router's 404; a handler's `LogicException` reached the caller unchanged |
| Requests over HTTP | served by kariricode/runtime (PHP-FPM driver, PHP's built-in server) with `HttpKernel` as the handler: the same 200, 400 and 404; the handler's exception answered by the runtime with its generic 500 body; a CORS preflight answered 204 by the outermost middleware |
| Environment | APP_ENV unset gave production; `staging` gave staging; `prod` stopped the entry script with 9303 |
| README examples, run outside the repository as printed, with `zend.assertions=1` | §3 to §8 pass (the tenant store is an inline loader); the other sections hold no PHP |

Each defect the CHANGELOG lists as fixed was reproduced on the 4.0.1
tarball's own classes, with kariricode/cache, logging, event-dispatcher,
dependency-injection and console installed from their main branches,
before it was written down: the DI container installed but the tarball's
anonymous stub used; a misspelt provider in `config/app.php` raised
nothing; `make('cache')` returned the no-op stub (`set()` false, `get()`
the default); the logger was `NullLogger` and the event dispatcher the
no-op stub; APP_ENV `prod` and an empty value gave `local` with debug on;
`ConsoleKernel` threw 9023 ("requires a Console\Application bound") with
the console's `Core\Application` bound; a handler's NotFound became
KernelException 9023, no longer a NotFound, repeating the original message
and its query string; two requests built a middleware twice; a failing
middleware factory's exception was missing from the chain.

## 3. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV 1.0.12 |
| Toolchain | KaririCode Devkit 1.3.1 with the root configs (ADR-011): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and phpstan-phpunit 2.1.4, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.10, tomasvotruba/cognitive-complexity 1.2.0; `kcode complexity`, `kcode secret:scan` and `kcode sbom` from the devkit |
| Lock | `composer.lock` resolved from Packagist with a clean Composer home; no path repository |
| `require-dev` | nyholm/psr7 ^1.8.2 (1.8.3): the PSR-7 implementation the suites build messages with; no QA tool |
| End-to-end packages (§2) | from their main branches through path repositories outside the repository: dependency-injection `2fb8d46`, tenancy `f33b4a3`, runtime `e427144`, circuit-breaker `9efc244`, http `9ba8436`, configurator `7fb1f62`; router 4.1.0 from Packagist |
| CI | the gates on PHP 8.4; the suites on PHP 8.5 with the lowest dependencies; dependency review on pull requests; actions pinned by commit SHA |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` FW 9300–9399 |
| Error codes | `FrameworkCode`, 12 codes in 9300–9322, prefix FW; the installed kariricode/exception 2.0.3, the lowest version allowed, lists the block as claimed, with its codes (§9) |

## 4. Conformance Rules (§29.2)

`ArfaConformanceTest` checks, on every source file unless noted:

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 role; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide (sources and tests) | §25 |
| Concrete classes are final | §5 |
| The application, the kernel, its layers and the boot report are final readonly | §5.2, §12 |
| Readonly classes declare no property hooks | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5, §12, §18 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, magic accessors) | §18, E-001 |
| Public methods are not bare getters or setters | §18 |
| Regular expressions (delimited by `/` or `#`) anchor the end with `\z`, never `$` | §24 |
| Call sites with three or more arguments name them (the printf family is exempt) | §30 |
| Providers and containers are kariricode/contract's; the only interface in the sources is the exception marker | ADR-003, ADR-005 |
| Enums are backed only with a written external contract: `Environment` (APP_ENV values), `FrameworkCode` | E-003 |
| Every directory is a namespace segment | PSR-4 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors; nothing throws an uncoded exception | §8 |
| Every concrete exception (2) belongs to exactly one contract family, implements the package marker and extends a kariricode/exception base | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions and the code range; the runtime requirements are exactly PHP, kariricode/contract, kariricode/exception and the three PSR-7/15 packages; the five suggestions; `require-dev` holds nyholm/psr7 only | §29.3 G4, E-044, §31 |
| Namespaces from outside the package are imported only where they belong (the DI contracts by `Application\` and `HttpKernel`, the environment contract by `Environment`, kariricode/exception by `Exception\`, PSR-7/15 by `Http\`) | §31 |
| Services keep no mutable state outside the documented exception: the registration window's flag | §12, ADR-001 |
| Every PSR interface the sources import comes from a direct requirement | §31 |
| No duck typing, no class looked up by name, no debugging calls (`method_exists`, `property_exists`, `class_exists`, `interface_exists`, `function_exists`, `enum_exists`, `new $class`, `is_callable`, `call_user_func`, `error_log`, dumps) | §30, ADR-003 |
| No method takes an `object` parameter | §30 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: lock committed, CI actions by commit SHA | §32 |

Two further tests check the documentation: 13 ADRs with the seven
canonical sections, this record's status line, the SECURITY.md sections
and the CHANGELOG headings; and that the README, SECURITY.md,
CONTRIBUTING.md, the ADRs, the SPEC, this record and the sources cite
Spec V4.3.3.

`CodeBlockRegistryTest` checks that `FrameworkCode` is a valid code
table, that the installed CODE-BLOCKS.md lists 9300–9399 under FW for
this package, as claimed or released, with no other row overlapping it,
and the documented sub-ranges.

## 5. Error Model (§8)

Every exception implements the marker `FrameworkException`, which
declares `$errorCode` (ADR-012): `ConfigurationException`
(Configuration; 9300–9304, 9310, 9311, 9320–9322) and
`ProviderException` (ContainerFailure; 9312, 9313, the provider's
exception kept as the previous one). `getCode()` is the `FrameworkCode`
number; messages start with `[FW_<code>]`, quote variables, classes and
service ids, and never contain a rejected value, a path or another
exception's message.

## 6. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---|---|
| Debug off unless local or testing; unknown APP_ENV refused (V13.4.2) | `EnvironmentTest`, `ApplicationStackTest` |
| Fail securely: the boot stops on any provider failure; get() refused while registering; kernel services checked at boot (V16.5.3) | the `fail-closed` group (35 tests) |
| No values, paths or nested messages in messages (V16.2.5, E-047) | `ExceptionsTest`, `ApplicationTest` |
| No shared mutable or static state (V15.4) | the conformance rules on static and service state |
| Paths stay inside the base path (CWE-22) | `ApplicationTest::aPathThatLeavesTheBasePathIsRefused` |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the
supply-chain controls.

## 7. Judgment Calls

| Topic | Decision | Reason |
|---|---|---|
| Scope | the kernel only: the two-phase boot, the environment and the HTTP kernel | the bridges, providers, patterns and kernels of the tarball guessed at other packages' APIs or broke §5.1, §12 and §30; components ship their own providers (ADR-007, ADR-009, ADR-010) |
| Version | 4.1.0 | nothing was tagged or published, but the 4.0.1 tarball's README and SPEC advertise the withdrawn APIs; 4.1.0 keeps one number from naming two packages |
| Dependencies | kariricode/contract, kariricode/exception, PSR-7/15; nothing probed by name | a missing component must fail at boot, not run as a no-op (ADR-003) |
| Container | any `BindableContainer`; none shipped | kariricode/dependency-injection implements the contract; a second container would duplicate it (SPEC-001 L-4) |
| Order of providers | the registration window refuses `get()` | the tarball's ADR-001 forbade it without enforcing it (ADR-001) |
| Boot state | carried by the container (`Application::class` bound first) | keeps the application readonly and makes a failed boot unrepeatable on the same container |
| Deferral | left to the container | kariricode/dependency-injection already defers (ADR-002) |
| Environment | unset means production, unknown values throw | ASVS V13.4.2; a typo must not turn debug on (ADR-008) |
| HTTP kernel | PSR-15 handler, built once, exceptions unchanged; own pipeline instead of kariricode/http's `MiddlewareDispatcher` | immutable, resolved at boot, no dependency on http and router (ADR-006) |
| Error handling | none installed | kariricode/runtime answers and logs exceptions (ADR-006, ADR-013) |
| Configuration files | not loaded | providers take their configuration as constructor values (ADR-013) |
| Code block | FW 9300–9399, proposed for kariricode/framework in the registry | 9000–9099 is console's (ADR-012) |
| Toolchain | KaririCode Devkit 1.3.1 | the shared checks live in the devkit since 1.3.0 (ADR-011) |
| Psalm | `NoInterfaceProperties` suppressed | Psalm 6.19 does not model PHP 8.4 interface properties (ADR-011) |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |

## 8. Mutation Testing

Infection 0.35.10 with `infection.json5`: every default mutator on
`src`, the unit and integration suites, only the test cases that cover
each mutant, a 5 s time-out.

| Run | Since the previous run | Mutants | Escaped | MSI | Covered-code MSI |
|---|---|---|---|---|---|
| 1 | first measurement | 162 | 2 | 98.77 % | 98.77 % |
| 2 | tests for keyed provider and middleware lists: the two `array_values()` calls, which no test had told apart | 162 | 0 | 100 % | 100 % |

Run 2 is this record's.

## 9. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | Closed 2026-12-06: kariricode/exception 2.0.3 lists FW 9300–9399 as claimed, with its codes; `composer.json` requires ^2.0.3, the lock holds 2.0.3, and `CodeBlockRegistryTest` requires the claim (the runs cited above used 2.0.2) | closed |
| 3 | kariricode/dependency-injection, the container the README uses, is private and not on Packagist | its release (SPEC-001 L-4) |
| 4 | Release v4.1.0 and the Packagist submission; the repository is private | the maintainer makes it public, tags the release and submits it |
| 5 | Console and queue kernels, attribute discovery | SPEC-001 L-2, L-3 |
