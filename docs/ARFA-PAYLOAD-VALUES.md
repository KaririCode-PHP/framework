# PayloadState value contract (breaking candidate, Framework #33)

Creation, transform results and protection callbacks accept null, scalars,
arrays and fully initialized final readonly PHP user records with no parent,
property hooks or methods except construction. Convert mutable models to
records before preparation completes. Convert enums to their backing values
and dates to explicit timestamp strings. Unsupported inputs fail with FW_9332.
This narrows the previous contract for Flow::run and Flow::runAsync too.

Array keys and iteration order survive capture. Aliases are detached, including
repeated references to the same input. A record keeps its identity, so even
a private nested array in a record must have no reference cells. Resources,
closures, cycles, uninitialized lazy objects and mutable descendants fail.
Each capture admits at most 64 container levels and one million total array
entries and record fields, counting shared branches on each visit.

Readers of published data and retained snapshots receive PHP values by value
and can share checked records. This also applies to processor arguments.
A standalone StateTransition constructed by application code outside the
state is not a validated publication. The clock and protection functions
remain trusted application services. Do not hydrate state from untrusted
serialized bytes or bypass constructors through reflection.

## Cost

Reads require no clone or deserialization. Each untrusted array result
requires a traversal, including an identity callback. The framework cannot
infer absence of PHP reference cells from equality of two arrays. Benchmark
this breaking change before release. The protection callbacks must preserve
the serialized form on round trip. Do not treat this draft as ARFA admission.

## Migration and array semantics

Keep the drift-only change independently deployable. Before adopting this
candidate, audit preparation outputs, stage return types, and both history
callbacks. Project mutable entities to scalar fields or constructor-only
records at those boundaries. Keep the original entity outside the state.
Test rejected inputs and replay stored histories before upgrading. FW_9332
can now occur for values PHP can serialize.

The validator inspects every cell for references, reuses unchanged arrays,
and replaces only alias cells and paths to changed children. Rebuilding
from an empty array loses the next append key after unset. Regression tests
append after deleting key 9 and check key 10 through reads and rollback.
The serialized hash still covers visible content, not PHP's append cursor.

A local PHP 8.4.28 run compared 24 alternating rounds in one process,
OPcache on, JIT and PCOV off. Each operation creates a state and performs
an identity transform with retention disabled. Relative to 97a100b the
paired median time increased 14% for 128 integers and 20% for 16 orders
of 16 two-field items each. Sharing unchanged branches preserves semantics
but did not improve elapsed time in these cases. Keep this experimental.

## Incremental transitions

Use $state->advance() for an explicit identity transition. It increments the
version and runs normal history policy handling with the published data and
hash. No arbitrary callback is inferred to be an identity transformation.

Use $state->replaceFields(['n' => 2]) on an array payload to replace existing
top-level fields with scalars or null. This validates and detaches just the
incoming cells and hashes the full result. New keys and composite inputs fall
back to validating the complete result. PHP still copies the top-level array
on write. Use transform() for arbitrary changes. Keep PHP serialization
settings stable over the lifetime of a state.

Rollback reuses the retained hash for ordinary snapshots. The result of an
unseal callback always goes through validation and hashing. Snapshot sealing,
sampling, timestamps and error propagation still run on the successor.

Run php benchmarks/arfa-incremental.php generic and repeat with incremental.
The CSV columns are shape, operation, round and microseconds per operation.
The five-update case includes creation and full history, identity includes
creation with retention disabled, rollback starts with a prepared history.
For a baseline run the same generic script against 9a502fe. Compare results
under the same PHP settings and alternate order. The design follows the
Parser experiments on [fused traversal](https://github.com/KaririCode-PHP/parser/blob/main/docs/quality/perf-j84-fused.md)
and [snapshot reuse](https://github.com/KaririCode-PHP/parser/blob/main/docs/quality/perf-g3-snapshot-record.md).

## Optional native scan for generic callbacks

The experimental kariricode_payload extension is opt-in. PHP remains the
default. On Linux with the matching PHP development tools, run
`bash native/payload/test.sh` from an initialized checkout. To benchmark,
build in a temporary copy of native/payload with phpize, then run
`./configure --enable-kariricode-payload && make`. Supply the absolute
path to modules/kariricode_payload.so via PHP's -d extension option for
each native run of benchmarks/arfa-incremental.php generic.

The internal scanner reads raw Zend cells without dereferencing them.
It can prove only that the tree contains plain arrays, scalars and null
within the limits. A reference, record, resource or over-budget scan
falls back to the full PHP validator. The physical scan counts holes as
work, while PHP still applies the logical entry limit. Neither code path
uses equality to infer ownership. The extension becomes part of the trusted
validation boundary when enabled. Only load a matching, reviewed build.
The PHP signature file is for static analyzers only and must never be loaded
as a runtime substitute.

Local experiment on PHP 8.4.28, OPcache CLI enabled, JIT and PCOV off.
Twelve balanced process triplets compared b3b1899, the optional dispatch
without the module, and the loaded module. Each process used generic mode,
two warmups and five measured rounds. Median paired time changes against
b3b1899 with the module loaded were -55.5% flat / -76.4% nested for creation
and identity, and -44.1% / -68.4% for five updates including creation.
A second in-process check alternating order over 24 pairs found faster
creation plus identity in 22/24 flat and 24/24 nested pairs. These are
plain-array results. The unloaded path showed mixed results, and no speedup
is claimed for scalars, fallback inputs, rollback or end-to-end applications.
