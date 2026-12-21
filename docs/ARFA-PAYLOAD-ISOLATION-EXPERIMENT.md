# ARFA PayloadState array isolation experiment

**Decision: do not ship the prototype as the default.** The comparison starts at
Framework #33, commit `01bdd03a3eb4688ac4f6b2ca322749f462429f94`. That revision
detects drift; it does not isolate a mutable payload.

## Observed behavior

A caller held a scalar by reference inside a nested array. After state creation
the caller changed 10 to 42. The baseline exposed 42 from the state and reported
broken integrity. A transform that returned two references to the same external
array also exposed 42 through history and reversion.

The prototype detached array reference cells at creation and on every successor,
before hashing and retaining the snapshot. The current state, retained snapshot
and reversion then all retained 10. Shared acyclic branches remained valid;
recursive arrays failed before publication. A mutable object still exposed 42
and the integrity check detected the change. These results prove isolation for
the tested array boundary only, not for arbitrary object graphs.

## Performance and gates

PHP 8.4.27, OPcache CLI on, JIT and PCOV off for measurement. Twelve paired
AB/BA runs in separate PHP processes, with 300 warm-up operations per shape.
Each measured operation creates a state and applies one identity transform
with retention disabled. The flat shape is a list of 128 integers; the nested
shape is 16 orders of 16 items. These are local microbenchmarks, not flow or
HTTP throughput. Do not interpret the scalar delta as a production regression
or attribute it to copying arrays.

| Shape | Baseline median | Prototype median | Median paired change |
| --- | ---: | ---: | ---: |
| Scalar | 2.56 µs | 3.15 µs | +13.8% |
| Flat array | 7.95 µs | 14.36 µs | +77.1% |
| Nested array | 49.38 µs | 143.87 µs | +177.6% |

The prototype's focused unit lane ran 39 tests and 160 assertions. PHPStan
passed; Psalm did not pass (three mixed assignments). Mutation thresholds were
not assessed. No production code or declarations change with this report.

## Acceptance boundary

A readonly property prevents property reassignment, not mutations to an object
reachable from its value. Copying an object only at ingress cannot protect
`PayloadState::$data` and `StateTransition::$snapshot` if readers receive
the same mutable instance. General serialization or cloning is not a
transparent substitute: both can invoke user code and change identity.

Before making an I1 claim, measure a bounded value boundary that preserves
the common case without recursive copying on every transition. Define which
payload shapes may cross it, and explicitly test compatibility where
processors return typed objects. The acceptance suite must show that
configuration, readers, callbacks, retention and reversion cannot mutate a
published state; rejected shapes must leave the predecessor untouched. Run
this on the real Framework candidate and bind independent evidence to the
tested SHA. No Configurator or static CLI result substitutes for this claim.
