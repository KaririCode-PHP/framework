<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\GraphQL;

use Closure;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Exception\InputRejectedException;
use KaririCode\GraphQL\Contract\Resolver;
use KaririCode\GraphQL\Core\Execution\ResolveInfo;
use Override;

// ── Integration: FlowResolver ────────────────────────────────────────
// A kariricode/graphql resolver that runs a flow through its FlowEdge.
// ─────────────────────────────────────────────────────────────────────

/**
 * Serves a FlowEdge as the resolver of a field of kariricode/graphql 6
 * (ADR-023): resolve() hands a GraphQLCall to the edge and returns what its
 * encoder answers, a value or a Deferred. data() builds the encoder a
 * field needs: the value `$data` shapes from a completed run, and for a
 * rejected one an InputRejectedException (9373), which the executor reports
 * as an error of the field with the errors in its extensions, the field
 * itself null. What a stage throws reaches the executor, which reports a
 * client fault and hides any other.
 *
 * Preconditions: the edge's decode closure takes a GraphQLCall.
 *
 * Thread-safety: immutable; the executor calls it for many fields of one
 * request, and the edge holds no per-call state.
 *
 * Side effects: what the flow does.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Core\Flow\Flow;
 * use KaririCode\Framework\Core\Flow\FlowEdge;
 * use KaririCode\Framework\Core\Flow\FlowResult;
 * use KaririCode\Framework\Core\Pipeline\Stage;
 * use KaririCode\Framework\Core\Pipeline\StatePipeline;
 * use KaririCode\Framework\Core\Preparation\Preparation;
 * use KaririCode\Framework\Core\Preparation\PreparationError;
 * use KaririCode\Framework\Core\State\RetentionPolicy;
 * use KaririCode\Framework\Integration\GraphQL\FlowResolver;
 * use KaririCode\Framework\Integration\GraphQL\GraphQLCall;
 * use KaririCode\GraphQL\Core\Definition\Argument;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\Executor;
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
 * $query = new ObjectType('Query', [new FieldDefinition(
 *     'quote',
 *     'Int',
 *     [new Argument('quantity', 'Int')],
 *     resolver: new FlowResolver(new FlowEdge(
 *         flow: $flow,
 *         decode: static fn(GraphQLCall $call): array => $call->arguments,
 *         encode: FlowResolver::data(
 *             static fn(FlowResult $result): int => $result->run?->state->data['total'],
 *         ),
 *     )),
 * )]);
 * $operation = new Operation(OperationType::Query, [new Field('quote', ['quantity' => 2])]);
 * $response = (new Executor(new Schema($query)))->execute($operation);
 *
 * assert($response->data === ['quote' => 1980]);
 * ```
 *
 * References: ADR-016, ADR-021, ADR-023; GraphQL October 2021 §6.4.2,
 * §7.1.2.
 *
 * @see https://github.com/KaririCode-PHP/graphql
 *
 * @api
 */
final readonly class FlowResolver implements Resolver
{
    /** @param FlowEdge<GraphQLCall> $edge the flow, decoding the call and encoding the field's value */
    public function __construct(
        public FlowEdge $edge,
    ) {}

    /** @param array<string, mixed> $arguments */
    #[Override]
    public function resolve(mixed $source, array $arguments, mixed $context, ResolveInfo $info): mixed
    {
        return $this->edge->handle(new GraphQLCall(source: $source, arguments: $arguments, context: $context, info: $info));
    }

    /**
     * The encoder of a field: the value `$data` shapes for a completed run;
     * for a rejected one it throws InputRejectedException (9373), which the
     * executor reports as the field's error.
     *
     * @param Closure(FlowResult, GraphQLCall): mixed $data
     *
     * @return Closure(FlowResult, GraphQLCall): mixed
     */
    public static function data(Closure $data): Closure
    {
        return static fn(FlowResult $result, GraphQLCall $call): mixed => $result->isRejected()
            ? throw InputRejectedException::byFlow($result->errors)
            : $data($result, $call);
    }
}
