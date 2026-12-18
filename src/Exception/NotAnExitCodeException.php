<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAnExitCodeException ────────────────────────────────
// A console edge whose encoder answers with no ExitCode (code 9370).
// ─────────────────────────────────────────────────────────────────────

/**
 * The encoder of the FlowEdge a FlowCommand serves answered with something
 * other than kariricode/console's ExitCode, so the command has no status
 * to exit with. The application wrote the encoder, so only a change of
 * its code fixes it (E-076); FlowCommand::report() is an encoder that
 * answers right.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9370
 * (FrameworkCode::NotAnExitCode). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * ConfigurationException, so a catch of that name takes it with the other
 * failures of its block.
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
 *     (new FlowCommand('import', 'Imports.', $edgeThatEncodesAnArray))->execute($input, $output);   // NotAnExitCodeException FW_9370
 *
 * References: ADR-022; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NotAnExitCodeException extends ConfigurationBase implements ConfigurationException
{
    /** What the encoder answered with instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAnExitCode, message: $message);
    }

    public static function fromEncoder(string $type): self
    {
        $failure = new self('The encoder of a console edge answers with a KaririCode\\Console\\Enum\\ExitCode, not ' . $type . '.');
        $failure->type = $type;

        return $failure;
    }
}
