<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAStateException ────────────────────────────────────
// A stage that returned no state (code 9344).
// ─────────────────────────────────────────────────────────────────────

/**
 * A stage returned something that is not a PayloadState. The stage fixes
 * it, so the family is Configuration (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9344
 * (FrameworkCode::NotAState). Its private constructor fixes the code; each
 * named constructor states one rule. It implements FlowException, so a
 * catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\State\PayloadState;
 * use KaririCode\Framework\Exception\NotAStateException;
 *
 * $pipeline = new StatePipeline([Stage::state('total', static fn(PayloadState $state): array => [])]);
 *
 * try {
 *     $pipeline->run(PayloadState::create(990));
 * } catch (NotAStateException $refused) {
 *     assert($refused->stage === 'total' && $refused->type === 'array');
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
final class NotAStateException extends ConfigurationBase implements FlowException
{
    /** The stage, by its name. */
    public private(set) string $stage = '';

    /** What it is instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAState, message: $message);
    }

    public static function returnedBy(string $stage, string $type): self
    {
        $failure = new self('The stage ' . self::quote($stage) . ' returned ' . $type . ', not a KaririCode\\Framework\\Core\\State\\PayloadState.');
        $failure->stage = $stage;
        $failure->type = $type;

        return $failure;
    }
}
