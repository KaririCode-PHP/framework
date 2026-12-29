# Quality record: Framework Exception 3 migration

Review date: 2026-12-29. Runtime and dependency candidate
[`c943965`](https://github.com/KaririCode-PHP/framework/commit/c943965fa9a3703ce6543d0f8b10c3e3625c24bc),
tree `320d802668e7512f85b724926091326d53ad0aa5`.
The package retains its declared Specification 4.8.1, ARFA 1.3 level 1
and ASVS 5.0 level 2. Hosted CI uses the admitted DevKit 1.14.0;
local checks use admitted DevKit 1.15.0 (PHAR SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`).
The latter checks Specification 4.11.0 and reports the declared-version
difference as one warning, not as newly certified Specification 4.11.0
adoption. The earlier [4.8.1 record](QD-V480-COMPLIANCE.md) remains
historical evidence.

## G1: automated evidence

| Check | Result at the recorded revision |
|---|---|
| [Hosted CI](https://github.com/KaririCode-PHP/framework/actions/runs/52498502639) | PASS, all four jobs including PHP 8.4 and lowest dependencies on PHP 8.5 |
| Unit, integration, conformance | PASS, 395 tests, 10,320 assertions |
| PHPStan, Psalm, coding style, complexity | PASS, 273 methods within budgets |
| Full Xdebug 3.4.5 coverage on PHP 8.4.29 | PASS, lines 818/819 (99.88%); branches 706/751 (94.01%); Core lines 567/567 and branches 559/576 (97.05%) |
| Mutation | PASS, 1,014 generated, 1,008 direct kills, four covered escapes, two errors; strict direct-kill ratio 99.41%, reported MSI and covered MSI 99.61%, mutation coverage 100% |
| Algorithmic cost | PASS, 88 files, zero findings |
| Specification check | PASS with one version warning; seven passed, zero failed or incomplete |
| Executable examples | PASS, 36 passed, 19 illustrative, zero failed |
| Documentation lint | PASS, 52 files, zero issues |
| Security | PASS at this revision, see G6 |

Coverage was collected with `kcode test --path-coverage --coverage-php`
on the complete ordinary suite. The published measurement reports
58.10% path coverage; neither 100% path coverage nor a different
branch denominator is claimed.

### Instruction-count lanes

PHP 8.4.28, Valgrind 3.24.0, original scripts and 1% tolerance. The
baseline is the main-only, separately authorized recalibration in
`abdd3b4`; this migration does not change that baseline, methodology,
or tolerance. The released DI 5.4.1 resolves the prior boot regression.

| Lane | Baseline | Candidate | Change |
|---|---:|---:|---:|
| ARFA core, OPcache | 53,887,789 | 53,294,187 | -1.10% |
| ARFA core, JIT | 56,049,274 | 55,488,028 | -1.00% |
| Kernel, OPcache | 7,211,301 | 6,949,510 | -3.63% |
| Kernel, JIT | 5,634,208 | 5,472,353 | -2.87% |
| Boot, OPcache | 18,442,075 | 17,837,650 | -3.28% |
| Boot, JIT | 23,473,950 | 17,850,883 | -23.95% |
| Integration, OPcache | 32,098,543 | 31,180,923 | -2.86% |
| Integration, JIT | 28,165,597 | 27,539,942 | -2.22% |

## G2–G5: migration-delta review

The review is scoped to the Exception 3 migration and DevKit adoption,
not a new independent certification of historical runtime behavior.

- G2: The README, upgrade instructions, changelog and SPEC-001
  identify Exception 3 as required, the optional protocol components
  and the released DI, gRPC and Queue development dependencies. All
  36 executable examples passed; no implementation is advertised
  from the separate ARFA experiment.
- G3: No P0 found in the reviewed runtime delta. The only production
  source change adds the shared Contract ClientSafe interface to
  InputRejectedException while retaining the GraphQL interface,
  its message, field extensions and FW_9373 classification.
  Tests exercise the refusal and preservation of the private cause
  without revealing its message. The dependency lock contains no
  Exception 2.x, and the lowest supported dependency suite passed.
- G4: Existing ARFA and ASVS declarations remain unchanged.
- G5: The migration adds no known antipattern in the reviewed delta;
  the first-party complexity scorer, conformance suite and static
  analysis pass. This does not close a general historical review of
  the package against every new Specification 4.11.0 requirement.

## G6: exact candidate security receipt

[Independent owner-controlled proof 52499186689](https://github.com/KaririCode-PHP/devkit/actions/runs/52499186689)
verified the exact candidate and its lock digests, completed all six
providers with zero findings, and passed the 128 fail-closed tests.
The artifact SHA-256 is
`688a58767adf37989745b021149b2a2b7ede37271f6a1c21f2b7969ec724da93`.
The policy, approved configuration and scanner versions were unchanged.
The documentation successor and final merge must receive fresh
exact-revision CI and G6 before release; this receipt is not relabeled.

