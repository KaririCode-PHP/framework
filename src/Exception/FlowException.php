<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

// ── Exception: FlowException ─────────────────────────────────────────
// A flow that could not go on (codes 9332, 9343, 9344, 9350).
// ─────────────────────────────────────────────────────────────────────

/**
 * A flow that could not go on: state data that does not serialize, a stage
 * that failed and halted the pipeline, a stage that returned no state, a
 * validation phase that answered out of contract.
 *
 * Implemented by the final failures NotAPreparationErrorException
 * (FW_9350), NotAStateException (FW_9344), StageFailedException (FW_9343),
 * UnhashableDataException (FW_9332). Since 6.0.0 it is an interface: each
 * failure is its own final class (ADR-019), and a catch of this name keeps
 * working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try { $state = $pipeline->run($state); } catch (FlowException $e) { $log->error($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface FlowException extends FrameworkException {}
