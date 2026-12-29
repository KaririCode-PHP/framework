<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

// ── Exception: FlowConfigurationException ────────────────────────────
// A flow, a state or adaptive control set up wrong (codes 9330, 9331, 9340–9342, 9345, 9360, 9361).
// ─────────────────────────────────────────────────────────────────────

/**
 * A flow, a state or adaptive control set up wrong: metadata, retention,
 * stage names, duplicate or unknown stages, an error strategy and its
 * handler, threshold rules.
 *
 * Implemented by the final failures DuplicateStageException (FW_9341),
 * ErrorHandlerMismatchException (FW_9342), InvalidMetadataException
 * (FW_9330), InvalidRetentionException (FW_9331), InvalidRuleException
 * (FW_9360), InvalidStageNameException (FW_9340), TooManyRulesException
 * (FW_9361), UnknownStageException (FW_9345). Since 6.0.0 it is an
 * interface: each failure is its own final class (ADR-019), and a catch of
 * this name keeps working.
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
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Exception\FlowConfigurationException;
 * use KaririCode\Framework\Exception\FrameworkCode;
 *
 * try {
 *     RetentionPolicy::bounded(0);
 * } catch (FlowConfigurationException $refused) {
 *     assert($refused->getCode() === FrameworkCode::InvalidRetention->value);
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
interface FlowConfigurationException extends FrameworkException {}
