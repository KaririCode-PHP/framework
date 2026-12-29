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
 * ```php
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Exception\FlowException;
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * $pipeline = new StatePipeline([
 *     Stage::data('charge', static fn(int $cents): int
 *         => throw new RuntimeException('Gateway down.')),
 * ]);
 *
 * try {
 *     $pipeline->run(PayloadState::create(990));
 * } catch (FlowException $refused) {
 *     assert($refused->getCode() === FrameworkCode::StageFailed->value);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface FlowException extends FrameworkException {}
