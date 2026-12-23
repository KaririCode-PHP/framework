# ADR-027: A Refusal Is an Answer of the Command

## Status

Accepted — unreleased (amends the Console bullet of ADR-022)

## Date

2026-12-23

## Context

Since ADR-026 a stage that refuses, with an exception whose family is the
caller's fault, halts the run with that exception, and each protocol answers by
its family. The console did not:

| A stage throws `NotFound` | The caller reads | Status |
|---|---|---|
| HTTP | problem details with the text of the refusal | 404 |
| console, 6.5.0 | `[CN_9002] The command "…" ended on an exception it did not catch.`, then the class and the message | 1 |

The same rule read as a defect of the application, and its status was the one
of a lost connection. Input the preparation rejects was already an answer:
`FlowCommand::report()` prints each error and exits 65 under either
`ExitCodePolicy`, since a command may return such a status itself
(kariricode/console ADR-017).

Specification ADR-001, decision 5, keeps the sysexits(3) codes opt-in, because
1 and 2 are a contract for scripts. That governs what the console's
`Application` answers for an exception a command did not catch.

## Decision

- **`FlowCommand::execute()` answers a refusal.** A refusal is what ADR-026
  says: an `Exception` for which `Category::isClientFault()` holds, thrown
  anywhere in the edge.
- **The message** is one line on the error output, `✗ <message>`, in the
  console's `<e>` style and escaped: the exception's own message, as the
  console prints any message to the person who runs the process (its ADR-017),
  or the text of the family when it is empty. Its class, file and line show at
  `-v` and its trace at `-vvv`, as the console does for a failure.
- **The exit code** is the one of the family in the matrix of Specification
  ADR-001, under either policy, like the 65 of a rejected input:

  | Family | Code |
  |---|---|
  | Validation | 65 `EX_DATAERR` |
  | Protocol | 64 `EX_USAGE` |
  | NotFound | 66 `EX_NOINPUT` |
  | Unauthenticated, PermissionDenied | 77 `EX_NOPERM` |
  | Conflict, ResourceExhausted | 75 `EX_TEMPFAIL` |

  `ExitCodePolicy::Sysexits->forFailure()` gives it, so the matrix has one
  copy.
- **Everything else still reaches the `Application`:** a failure (9343 and any
  other exception that is no refusal), an `Error`, and an exception of the
  console's own, whose word and usage status only the `Application` knows.

## Consequences

- One rule gives a refusal on every protocol. A script tells "it does not
  exist" (66) from "try again later" (75) and from a failure (1).
- **A command whose stage refuses exits 64 to 77 where it exited 1.** A script
  that tests for a status other than 0 sees no difference; one that tests for 1
  does.
- The console's middleware receives an exit code and not an exception: a span
  of its `ObservabilityMiddleware` holds the status and no exception event.
  `observeFailure` of the edge still receives the refusal (ADR-024).
- A command that is no `FlowCommand` does not change.

## Alternatives Considered

- **Exit 1 unless the application opts in to sysexits.** The command does not
  know the policy of its `Application`, and the same command would answer a
  rejected input by its family and a refusal of a stage without one.
- **65 for every refusal.** It says that the input data is wrong; an item that
  does not exist, or a role that may not, is something else.
- **The text of `Failure`, as HTTP shows it.** For a `Conflict` or a
  `PermissionDenied` that is not `ClientSafe` it is a generic text, written for
  a remote caller (Specification ADR-001, decision 3). The person at the
  terminal runs the process and reads the message today.
- **Changing the console's `Application`.** It would reach every command, and
  the statuses of the console are its contract (its ADR-017).

## References

- ADR-016, ADR-022, ADR-024, ADR-026; kariricode/console ADR-017.
- KaririCode Specification ADR-001, decisions 3 and 5.
- sysexits(3): https://man.freebsd.org/cgi/man.cgi?query=sysexits
