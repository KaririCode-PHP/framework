# The cost of the ARFA core

A `PayloadState` never changes in place, records every change in its
history and hashes its data with SHA-256 (ARFA 1.3 invariant I4). Those
guarantees have a price per stage, paid on every run of a pipeline. This
page measures it, explains where it comes from and says what the
specification gets wrong about it.

## How it was measured

ARFA 1.3 §11.1 asks a benchmark to state the hardware, the runtime, the
workload, the tool and the baseline. KaririCode Specification 4.6 §13.4
adds that a claim of speed rests on times compared within one run, and that
instruction counts guard against regressions.

| Field | This measurement |
|---|---|
| Hardware | PENDING_HARDWARE |
| Runtime | PENDING_RUNTIME |
| Workload | Five pure stages over arrays of 20, 200 and 2,000 fields of 40 characters; each stage returns a new array |
| Tool | [`benchmarks/arfa-core.php`](../../benchmarks/arfa-core.php) (`composer bench`): the median of 7 runs |
| Baseline | The same five closures called directly, in the same run |
| Regression gate | `kcode perf:cachegrind` counts the instructions of [`tools/quality/devkit-instructions.php`](../../tools/quality/devkit-instructions.php) and fails when they grow more than 1% over [`tools/quality/devkit-instructions.json`](../../tools/quality/devkit-instructions.json) |

## The results

PENDING_RESULTS

## Where the time goes

Every state hashes its data: `create()` once, each `transform()` once, so
a run of five stages computes six SHA-256 hashes of `serialize($data)`.
The hash is what grows with the data. Retention changes the memory a
history keeps, not the time: a run with retention disabled costs about the
same as one with full retention, because it hashes as many times. Sealing
adds what the seal function costs, which is the application's
cryptography.

## What ARFA 1.3 gets wrong

- §11.2 lists `create()` and `transform()` as O(1). With invariant I4 each
  of them is O(size of the data): the SHA-256 of `serialize()` reads all of
  it.
- §11.3 estimates the hash at 2–8% of a state and suggests disabling it in
  pipelines that are not audited, but invariant I4 is required at the Core
  level (§6.2), so an implementation cannot disable it and still conform.
- §12.2 says the hash chain detects tampering. An unkeyed SHA-256 chain
  detects a change made in place, but whoever can rewrite a stored history
  can recompute its hashes; detecting that needs a keyed hash (HMAC) or the
  newest hash kept somewhere the writer cannot reach.

Choosing the hash belongs to ARFA, not to this package: ARFA 1.4 is the
place to make it declarable, SHA-256 or HMAC-SHA-256 for histories that are
audited or stored, a fast non-cryptographic hash such as xxh128 for
integrity inside one process.

## Repeat the measurement

```bash
composer install
composer bench                 # the table above, on your machine
composer perf-cachegrind       # needs Valgrind; compares instructions with the baseline
```

Compare the rows of one run with each other, not the numbers of two
machines.
