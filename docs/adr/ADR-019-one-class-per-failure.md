# ADR-019: One Final Class per Failure

## Status

Accepted — 6.0.0 (amends ADR-012)

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a final class on
the base of its family; its private constructor fixes the code; each
public static named constructor states one rule and takes no text from its
caller. The family follows who can fix the failure: a call the calling code
got wrong is a Configuration failure (E-076).

Framework 5.0.0 kept four classes for twenty-four codes (ADR-012).
`ConfigurationException` carried ten codes, `FlowConfigurationException`
eight, `FlowException` four and `ProviderException` two.
`serviceUnresolvable()` took the role of the service as text, one named
constructor answered both a strategy without a handler and a handler
without its strategy, and one answered three different ways a validation
phase can break its contract. `FlowException` was a Runtime failure for
state data that does not serialize, a stage that returned no state and a
validation phase that answered out of contract, which only the code of the
application can fix.

## Decision

- **One final class per code.** Twenty-four final classes, one per
  `FrameworkCode` case, each with a private constructor that fixes its
  code, such as `InvalidBasePathException` (9300), `ServiceUnresolvableException`
  (9322), `StageFailedException` (9343) and `TooManyRulesException` (9361).
  The README lists them with their named constructors.
- **No text from callers.** `ServiceUnresolvableException::requestHandler()`
  and `middleware()` replace the role given as text;
  `ErrorHandlerMismatchException::customWithoutHandler()` and
  `handlerWithoutCustom()`, `NotAPreparationErrorException::returned()`,
  `listHolding()` and `invalidWithoutErrors()`,
  `InvalidRuleException::unknownMetric()`, `notFinite()` and
  `notAThresholdRule()` name each rule. What a failure names is typed data:
  `$provider`, `$id`, `$type`, `$stage`, `$state`, `$limit`.
- **Families by who fixes the failure.** State data that does not serialize
  (9332), a stage that returned no state (9344) and a validation phase that
  answered out of contract (9350) become Configuration failures (E-076). A
  stage that failed (9343) stays Runtime, and a provider that failed
  (9312, 9313) stays ContainerFailure.
- **Interfaces keep the 5.x names.** `ConfigurationException`,
  `FlowConfigurationException`, `FlowException` and `ProviderException`
  become interfaces of their codes, so a `catch` of them keeps working;
  every failure still implements `FrameworkException`.

## Consequences

### Positive

- A handler reads the class and its typed data, or catches an interface as
  before; each rule has one wording, written once in its class.

### Negative

- A major release: the named constructors change, `FlowException::$state`
  moves to `StageFailedException::$state`, and a `catch` of `Runtime` no
  longer takes 9332, 9344 or 9350. The README's "Upgrading from 5.x" maps
  every 5.x named constructor.

## Alternatives Considered

- **Keep the four classes.** Rejected: §8.4 gives each code its class, and
  three named constructors folded several rules into one.
- **Keep 9332, 9344 and 9350 Runtime failures.** Rejected: a retry runs the
  same code into the same failure; a queue should move the job to its dead
  letters at once, as it does for a Configuration failure.

## References

- KaririCode Specification 4.8.1 §8.4; errata E-047, E-073 to E-076.
- ADR-012; ADR-015.
