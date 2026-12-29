<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: FrameworkException ────────────────────────────────────
// The marker every exception of the package carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets an application catch every failure of the kernel in one place,
 * while each exception still belongs to one kariricode/contract family
 * (Configuration, ContainerFailure, Runtime or Validation) through its
 * kariricode/exception base. `$errorCode` is the FrameworkCode case;
 * getCode() is its number.
 *
 * Preconditions: implemented only by this package's exceptions.
 *
 * Thread-safety: exceptions are created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Exception\FrameworkCode;
 * use KaririCode\Framework\Exception\FrameworkException;
 *
 * try {
 *     Stage::data('Validate Order', static fn(mixed $order): mixed => $order);
 * } catch (FrameworkException $refused) {
 *     assert($refused->errorCode === FrameworkCode::InvalidStageName);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-012, ADR-022; kariricode/contract ADR-005 (exception
 * families); Spec V4.3.3 §8.4.
 *
 * @api
 */
interface FrameworkException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
