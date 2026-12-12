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
| Hardware | GitHub-hosted runner `ubuntu-24.04`: AMD EPYC 9V74, 4 vCPUs, 16 GB |
| Runtime | PHP 8.4.28 CLI, OPcache on, the tracing JIT setup-php enables (`opcache.jit=1235`), no PCOV or Xdebug |
| Workload | Five pure stages over arrays of 20, 200 and 2,000 fields of 40 characters; each stage returns a new array |
| Tool | [`benchmarks/arfa-core.php`](../../benchmarks/arfa-core.php) (`composer bench`): the median of 7 runs |
| Baseline | The same five closures called directly, in the same run |
| Regression gate | `kcode perf:cachegrind` counts the instructions of [`tools/quality/devkit-instructions.php`](../../tools/quality/devkit-instructions.php) and fails when they grow more than 1% over [`tools/quality/devkit-instructions.json`](../../tools/quality/devkit-instructions.json) |

## The results

Run [49020566073](https://github.com/KaririCode-PHP/framework/actions/runs/49020566073) of
2026-12-12, the first of its two passes; the second pass, in the same job,
differs by at most 0.7 µs at 1 KB and 12 KB and by at most 0.6% at 130 KB.
The pipeline columns are one run of five stages, from `create()` to the
`PipelineRun`.

| Payload (serialized) | 5 plain closures | Pipeline, full retention | Pipeline, retention disabled | Pipeline, sealed | Extra per stage | serialize + SHA-256 | serialize + xxh128 |
|---|---|---|---|---|---|---|---|
| 1,257 B | 0.9 µs | 19.8 µs | 19.5 µs | 22.1 µs | 3.8 µs | 1.3 µs | 0.6 µs |
| 12,698 B | 6.1 µs | 88.6 µs | 88.6 µs | 93.1 µs | 16.5 µs | 12.1 µs | 5.0 µs |
| 129,899 B | 53.8 µs | 785.2 µs | 784.4 µs | 819.6 µs | 146.3 µs | 118.5 µs | 46.2 µs |

`AdaptiveControl::evaluate()` with 32 rules took 4.6 µs. The instruction
baseline of the same commit holds 54,660,269 instructions for one pass of
the workload (100 runs of the pipeline over 1 KB, then 32 rules), in
OPcache mode.

## Where the time goes

Every state hashes its data: `create()` once, each `transform()` once, so
a run of five stages serializes its data and hashes it six times. That is
what grows with the data: at 130 KB the six hashes take about 710 µs of the
785 µs a run costs, nine tenths of it; at 1 KB, about 8 µs of 20, and the
rest is the objects and closures of the state and the pipeline, about
2.4 µs per stage.

The hash itself depends on the machine and the PHP build. On this runner,
`serialize()` is about 45 µs of the 118 µs at 130 KB and SHA-256 the other
73 µs; on a virtual machine with a 2.1 GHz Intel Xeon and PHP 8.3.6,
measured in a run of its own, SHA-256 alone took 531 µs for the same data.
A fast non-cryptographic hash such as xxh128 removes most of the hash and
none of `serialize()`.

Retention changes the memory a history keeps, not the time: a run with
retention disabled costs the same as one with full retention, because it
hashes as many times. Sealing adds what the seal function costs, here an
in-place string reversal, about 2 to 35 µs a run; with real encryption it
is the cost of the application's cryptography.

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
