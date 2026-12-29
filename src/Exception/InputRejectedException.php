<?php

declare(strict_types=1);

namespace KaririCode\Framework\Exception;

use KaririCode\Contract\Exception\ClientSafe as PublicMessage;
use KaririCode\Exception\Category;
use KaririCode\Exception\ValidationException;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\GraphQL\Contract\ClientSafe;
use Override;

// ── Exception: InputRejectedException ────────────────────────────────
// A GraphQL field whose arguments the flow rejected (code 9373).
// ─────────────────────────────────────────────────────────────────────

/**
 * The preparation of the flow a FlowResolver serves rejected the arguments
 * of a GraphQL field. The client sent them, so the family is Validation.
 * Both Contract and GraphQL ClientSafe share the same fixed public
 * text. GraphQL also supplies the category `code`, the `reason` FW_9373
 * and the `errors`, each with its field, code and message, in the shape
 * kariricode/websocket gives a failure (ADR-023). The errors are typed
 * data too; the message repeats none of them (E-047). It loads only where
 * kariricode/graphql is installed, as the FlowResolver that throws it.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-019): a kariricode/contract Validation failure, code FW_9373
 * (FrameworkCode::InputRejected). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Exception\InputRejectedException;
 * use KaririCode\Framework\Integration\GraphQL\FlowResolver;
 * use KaririCode\Framework\Integration\GraphQL\GraphQLCall;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ResolveInfo;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $flow = new Flow(
 *     preparation: new Preparation(
 *         sanitize: static fn(mixed $raw): mixed => $raw,
 *         validate: static fn(array $order): array => $order['quantity'] > 0
 *             ? []
 *             : [new PreparationError('quantity', 'min', 'Order at least one.')],
 *         transform: static fn(mixed $clean): mixed => $clean,
 *         construct: static fn(mixed $order): mixed => $order,
 *     ),
 *     pipeline: new StatePipeline([Stage::data('total', static fn(array $order): array
 *         => [...$order, 'total' => $order['quantity'] * 990])]),
 *     retention: RetentionPolicy::bounded(5),
 * );
 * $orders = new ObjectType('Query', [new FieldDefinition('order', 'Int')]);
 * $info = new ResolveInfo(
 *     'order', [], $orders, $orders, ['order'], new Schema($orders),
 *     new Operation(OperationType::Query, [new Field('order')]), [], null,
 * );
 * $encode = FlowResolver::data(static fn(FlowResult $result): mixed => $result->run?->state->data);
 * $call = new GraphQLCall(null, ['quantity' => 0], null, $info);
 *
 * try {
 *     $encode($flow->run($call->arguments), $call);
 * } catch (InputRejectedException $refused) {
 *     assert($refused->errors[0]->field === 'quantity'
 *         && $refused->clientMessage() === 'The input was rejected.');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-023; GraphQL October 2021 §7.1.2 (errors);
 * KaririCode Specification ADR-001; KaririCode Specification 4.8.1 §8.4;
 * ADR-012, ADR-019.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
final class InputRejectedException extends ValidationException implements FrameworkException, ClientSafe, PublicMessage
{
    /** @var list<PreparationError> What the preparation rejected. */
    public private(set) array $errors = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: FrameworkCode::InputRejected, message: $message);
    }

    /** @param list<PreparationError> $errors */
    public static function byFlow(array $errors): self
    {
        $failure = new self('The preparation of the flow rejected the arguments of the field; the errors are data.');
        $failure->errors = $errors;

        return $failure;
    }

    #[Override]
    public function clientMessage(): string
    {
        return 'The input was rejected.';
    }

    /** @return array{code: string, reason: string, errors: list<array{field: string, code: string, message: string}>} */
    #[Override]
    public function extensions(): array
    {
        return [
            'code' => Category::Validation->value,
            'reason' => 'FW_' . FrameworkCode::InputRejected->value,
            'errors' => array_map(static fn(PreparationError $error): array => ['field' => $error->field, 'code' => $error->code, 'message' => $error->message], $this->errors),
        ];
    }
}
