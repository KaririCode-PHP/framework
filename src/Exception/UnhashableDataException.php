<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use Throwable;

// ── Exception: UnhashableDataException ───────────────────────────────
// State data that does not serialize (code 9332).
// ─────────────────────────────────────────────────────────────────────

/**
 * The data of a state does not serialize for its SHA-256 hash (ARFA 1.3
 * invariant I4): it holds a closure or a resource. The code that builds
 * the state fixes it, so the family is Configuration (E-076). The failure
 * of serialize() is the previous exception.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9332
 * (FrameworkCode::UnhashableData). Its private constructor fixes the code;
 * each named constructor states one rule. It implements FlowException, so
 * a catch of that name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\UnhashableDataException;
 *
 * try {
 *     PayloadState::create(['callback' => static fn(): int => 1]);
 * } catch (UnhashableDataException $refused) {
 *     assert($refused->errorCode === FrameworkCode::UnhashableData);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-015; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class UnhashableDataException extends ConfigurationBase implements FlowException
{
    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: FrameworkCode::UnhashableData, message: $message, previous: $previous);
    }

    public static function unsafeValue(): self
    {
        return new self('State requires a bounded tree of scalars, null, arrays or immutable records (ARFA I1).', new \InvalidArgumentException('Unsupported payload shape.'));
    }

    public static function forState(Throwable $previous): self
    {
        return new self('The data of a state must serialize for its SHA-256 hash (ARFA 1.3 invariant I4); keep closures and resources out of it.', $previous);
    }
}
