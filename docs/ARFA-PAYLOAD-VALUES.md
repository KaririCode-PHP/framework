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
