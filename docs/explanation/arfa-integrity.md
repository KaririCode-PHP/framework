# ARFA 1.3 integrity experiment (KC-24)

Framework 7ac3cc689385b8a62ea9a082d123647aa7b8845b plus the companion benchmark,
Linux x86_64 cloud worker (image digest unavailable), AMD EPYC 9V74, 2 vCPU,
8 GiB, PHP CLI 8.4.27, OPcache and JIT off. Install with
`composer install --no-dev --no-plugins --no-scripts` using composer.lock SHA-256
`e225fb59e493788ee87d16ee4d7c5b7f78ff251451362adb8e63459e6556cb5f`.
Run `composer bench` then `php benchmarks/arfa-integrity.php 100`.
The existing five-stage full pipeline took 20.7, 94.3 and 840.9 µs
at 1,257, 12,698 and 129,899 serialized bytes (seven-run medians).

[Sorted samples](../../benchmarks/arfa-integrity.csv) give seven means of 100
calls after warmup, in µs. CI uses one call per round without timing gates.
Serialization plus SHA-256 took 88.31 µs for 131,234 bytes (0.67 ns/B)
and 0.346 µs for 139 bytes (2.49 ns/B). Fixed costs matter.
xxh128 took 9.184 and 0.237 µs respectively, for comparison only.
It lacks cryptographic collision resistance and cannot satisfy I4.

| State and stages | Full median (range), µs | Last two | Disabled |
| --- | --- | --- | --- |
| Inline ×5 | 1065 (1049–1081) | 802 | 623 |
| Reference ×5 | 101 (98–104) | 100 | 96 |
| Inline ×1 | 351 (350–356) | 356 | 262 |
| Reference ×1 | 90 (88–100) | 91 | 99 |

Both paths start with a known digest, verify the same 128 KiB document once
at output, check the counter and scan retained history. Inline requires zero
lookups. Reference requires one in-memory read by ID and revision. Its history
covers the reference and digest. Replay also requires immutable external bytes
for every retained revision. Storage latency and digest preparation are excluded.
Five pure increments produce version 6 or version 2 when fused. Fusion loses four
observable transitions. Never cross a failure, checkpoint or undo boundary.

The fixture is JSON of the public history from v4.2.0 (b2ff31d), starting at
an array with n = 0 and transforming to n = 1 then 2. Replay checks both digests
per transition and reversion. This tests PHP serialization compatibility for
these values only. JSON is a test carrier. A changed retained object fails
verification. Empty history passes vacuously. Neither metadata nor timestamps
are authenticated. An attacker able to rewrite all hashes can replace history.
Use separately protected keys for authentication and an independent trusted
head to detect rollback. Retention controls evidence, not I4. No runtime,
contract or conformance change. Removing the experiment leaves SHA-256 intact.
