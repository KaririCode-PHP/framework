<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: NotAGrpcResponseException ─────────────────────────────
// A gRPC edge whose encoder answers with no GrpcResponse (code 9372).
// ─────────────────────────────────────────────────────────────────────

/**
 * The encoder of a FlowEdge that a FlowService serves as a gRPC method
 * answered with something other than kariricode/grpc's GrpcResponse, so
 * the call has no status to end with. The application wrote the encoder,
 * so only a change of its code fixes it (E-076); FlowService::reply()
 * builds an encoder that answers right.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Configuration failure, code FW_9372
 * (FrameworkCode::NotAGrpcResponse). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 *     (new FlowService('shop.Orders', ['Place' => $edgeThatEncodesAString]))->handle('Place', $request);   // NotAGrpcResponseException FW_9372
 *
 * References: ADR-023; KaririCode Specification 4.8.1 §8.4; ADR-012,
 * ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class NotAGrpcResponseException extends ConfigurationBase implements ConfigurationException
{
    /** What the encoder answered with instead, as get_debug_type() names it. */
    public private(set) string $type = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::NotAGrpcResponse, message: $message);
    }

    public static function fromEncoder(string $type): self
    {
        $failure = new self('The encoder of a gRPC edge answers with a KaririCode\\Grpc\\Core\\Message\\GrpcResponse, not ' . $type . '.');
        $failure->type = $type;

        return $failure;
    }
}
