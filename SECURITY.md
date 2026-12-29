# Security Policy — kariricode/framework

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification 4.11.0 §8.3, §12, §18, §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 6.x | Supported |
| < 6.0 | Not supported |
| The 4.0.1 tarball | Not supported; it ran without cache, logs or events when the class names it guessed did not match, turned an unknown APP_ENV into a debug environment and dropped misspelt providers silently (see CHANGELOG, Fixed) |

## Threat Model

The kernel assembles an application from objects the entry script gives
it: a container, providers, an environment, a request handler and
middleware. The entry script, the providers and their configuration are
trusted; the environment variables come from the deployment; requests
come from anyone. The threats are an application that boots in a weaker
state than intended (debug on, a security component missing), a failure
taken for success, request data leaking into messages, and state shared
across requests.

```
entry script ─► Application::create ─► boot(): register all ─► boot all ─► BootReport
                     │                        │ get() refused (9311)
                     └─ Environment::fromResolver (unknown value: 9303)
request ─► runtime ─► HttpKernel ─► middleware … ─► request handler ─► response
                         exceptions pass unchanged ◄──────────┘ (the runtime answers 500, logs)
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Debug output in production | an unknown APP_ENV is refused; unset means production; `isDebug()` only for local and testing | an operator can still set `local` in production | V13.4.2 |
| A component silently missing | nothing is probed by class name and nothing falls back to a no-op; providers are objects; a provider that throws stops the boot; a package manifest cache that is missing, damaged or does not match the Composer files is built again | the entry script decides which providers to list; the cache file is trusted, so only the application may write it; the cache compares the size and the modification time of the Composer files, and a change that keeps both goes unnoticed | V16.5.3 |
| An order-dependent provider booting half-configured | `get()` refused while providers register; every `boot()` runs after every `register()` | a provider can still misbehave inside `boot()` | V16.5.3 |
| A middleware dropped by a typo | `fromContainer()` resolves every id at boot and refuses a missing or wrong service | — | V16.5.3 |
| An exception's family lost | pipeline exceptions reach the runtime unchanged; NotFound stays NotFound | the runtime or an error middleware maps families to statuses | V16.5.3 |
| Request data in messages and logs | messages name variables, classes and ids only; nested messages stay in the previous exception | the previous exception's message is the component's | V16.2.5 |
| State shared between requests | the application, the kernel and its layers are immutable; no static state; one flag, closed at boot | middleware written by the application must be stateless itself | V15.4 |
| Path traversal through `path()` | `..` segments, absolute paths and NUL bytes refused | — | — (CWE-22) |
| Invalid input reaching domain types or the state | `Preparation` transforms and constructs the DPO only when validation returned no error; a rejected input creates no state; a validation phase that returns anything else stops with 9350 | the phases' rules are the application's | V2.2.1 |
| A failed stage taken for a result | `StatePipeline` fails fast by default (9343, the error in the state); collecting errors is an explicit strategy; an `Error` always reaches the caller | under Accumulate the caller must read `$state->errors` | V16.5.3 |
| A failure lost on an event loop | `AsyncPipeline` applies the same strategy on the chain; `runAsync()` and `handleAsync()` never throw, and every failure (9343, 9344, an `Error`, what a closure threw) rejects the promise they return | a caller that attaches no rejection handler loses the failure, as with any promise | V16.5.3 |
| State tampered with or changed in place | `PayloadState` is immutable and hashes every version; `hasIntactHistory()` detects a snapshot changed after it was recorded | objects inside the data must be readonly to be protected | V15.4 |
| Personal data kept in the history | `RetentionPolicy::sealedWith()` stores snapshots sealed by the application's encryption; retention policies bound the history; `withoutHistory()` purges it; a key per entity shreds its histories | the seal's fields and keys are the application's; an unsealed policy keeps whole copies of the data | V14.2.4 (ARFA 1.3 §12.5) |

## ASVS 5.0

Level 2 is the target. The controls above map to these tests:

| Control | ASVS 5.0 | Test |
|---|---|---|
| APP_ENV fails closed | V13.4.2 | `EnvironmentTest` (the `fail-closed` group), `ApplicationStackTest::aTypoInAppEnvStopsTheApplicationBeforeItIsBuilt` |
| Boot stops on any provider failure; get() refused while registering | V16.5.3 | `ApplicationTest`, `RegistrationContainerTest`, `ApplicationStackTest` |
| Kernel services checked at boot; exceptions unchanged | V16.5.3 | `HttpKernelTest` |
| A package manifest cache that is damaged or does not match the Composer files is built again | V16.5.3 | `PackageManifestTest::aStaleOrDamagedCacheIsBuiltAgain` |
| No values, paths or nested messages in messages | V16.2.5 | `ExceptionsTest`, `ApplicationTest` |
| Nothing probed by class name; no static state | V16.5.3, V15.4 | the conformance rules (`noDuckTypingOrDebuggingCallsRemain`, `noTypeKeepsMutableStaticState`, `servicesKeepNoMutableStateOutsideTheDocumentedExceptions`) |
| Input validated before use | V2.2.1 | `PreparationTest`, `FlowTest` (the `fail-closed` group) |
| Failures fail closed | V16.5.3 | `StatePipelineTest`, `FlowTest` (the `fail-closed` group) |
| Immutable, hashed state | V15.4 | `PayloadStateTest` |
| Sealed, bounded and purged history | V14.2.4 | `PayloadStateTest::aSealingPolicyKeepsSnapshotsSealedAndOpensThemToRevertAndToVerify`, `theHistoryCanBePurged` |
| Failures on promises reject the promise, under the same strategies | V16.5.3 | `AsyncPipelineTest`, `AsyncFlowTest` (the `fail-closed` group) |
| Remediation deadlines | V15.1.1 | [the table above](#risk-based-remediation-targets), a document |
| No secrets committed | — | `kcode secret:scan` and its self-test |

## Supply Chain

- Runtime dependencies: `kariricode/contract` (the interfaces of the container, the
  providers, the environment, the promises and the processors), `kariricode/exception`
  (the bases of the exceptions, their codes and `Failure`), `psr/clock` (the clock that
  the states read and that the application binds for its providers), and
  `psr/http-message`, `psr/http-server-handler` and `psr/http-server-middleware`
  (the HTTP kernel). The application installs the packages of the
  [integrations](README.md#integration) that it uses.
- The package has no network or process access of its own.
  `PackageManifest` reads the JSON files of Composer, and `cached()` writes
  the cache file that the application names: keep that file writable only by
  the application. `path()` only joins strings. The promises of `AsyncPipeline` come
  from the application, through kariricode/contract's port: no event
  loop is required.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository; `require-dev` holds
  kariricode/console, graphql, grpc, observability, queue and websocket, which
  the adapters serve, kariricode/http, which the suites build messages with,
  and kariricode/dependency-injection,
  the container the guides' examples boot (ADR-014), no QA tool.
- `composer security` validates the manifest and the lock, audits the
  lock and the toolchain lock (`.kcode/composer.lock`) for advisories,
  scans the tree for secrets (`kcode secret:scan`) and runs the
  fail-closed tests (`kcode test --group=fail-closed`).
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`); CI
  keeps it as a build artifact.
- The toolchain is pinned in `devkit.php` and locked in `devkit.lock`, which is
  committed and which `kcode init` installs into `.kcode/`; CI installs the
  `kcode` release named in `.github/workflows/ci.yml` for
  the gates and the documentation examples, with a verified SHA-256,
  pins every action by its full commit SHA and runs the dependency
  review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## Hardening checklist for applications

- Set APP_ENV explicitly in every deployment; keep `local` and `testing`
  out of production.
- Build the kernel with `fromContainer()` at boot, so a missing
  middleware fails the deployment, not a request.
- Put an error middleware or kariricode/runtime in front of the kernel,
  so exceptions become generic responses and reach the log.
- List kariricode/error-handling's provider, so kariricode/runtime
  installs the process-level net: a PHP warning fails the request instead
  of passing unnoticed, and each failure is reported once, under a
  correlation ID.
- Keep request state out of middleware and providers; under worker
  runtimes, register request state in kariricode/runtime's sandbox.
- On an event loop, attach a rejection handler to every promise
  `runAsync()` or `handleAsync()` returns, and give the stages
  non-blocking drivers: a blocking call stalls every request on the loop,
  and nothing reports it yet (ADR-017, step 3).
