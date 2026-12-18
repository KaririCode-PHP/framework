# ADR-012: Coded Exceptions in FW 9300–9399

## Status

Accepted — V4.1.0

## Date

2026-12-06

## Context

The tarball's exceptions extended an SPL `RuntimeException` with string
codes `FW-9000` to `FW-9042` in 9000–9099, a block console 4.6.0 has
since released (9001–9007). Several messages interpolated another
exception's message or a rejected value.

### Prior Art

- kariricode/exception 2.0: ErrorCode enums, one block per package in
  CODE-BLOCKS.md, family bases tied to kariricode/contract's exception
  families, messages prefixed `[XX_NNNN]` and neutralised.
- CODE-BLOCKS.md lists 9300–9399 under FW for kariricode/framework
  (proposed; "from 9000–9099, codes shift by +300").
- Spec V4.3.3 E-047: rejected values are never echoed into messages.

## Decision

- `FrameworkCode` (prefix FW, block 9300–9399): 9300–9309 the
  application's configuration, 9310–9319 the boot, 9320–9329 the HTTP
  kernel, 9330–9399 unused.
- Two concrete exceptions, both implementing the `FrameworkException`
  marker: `ConfigurationException` (Configuration family; 9300–9304,
  9310, 9311, 9320–9322) and `ProviderException` (ContainerFailure;
  9312, 9313), built only by named constructors.
- Messages name variables, classes and service ids; never a rejected
  value, a path or another exception's message, which stays in the
  previous exception.

## Consequences

### Positive

- One catch for the kernel, a family per kind of failure, codes the
  registry can check.

### Negative

- Code that compared the tarball's string codes reads `$errorCode`.

## Alternatives Considered

- **Keep 9000–9099:** taken by console.

## References

- kariricode/exception CODE-BLOCKS.md; Spec V4.3.3 §8.4, E-047.

## Amendment — 6.0.0 (2026-12-18)

ADR-019 gives each code its own final class: the four exceptions of this
record become interfaces of the same names, and 9332, 9344 and 9350 become
Configuration failures. The block, its codes and the rule that messages
never echo a rejected value stay as this record decided.
