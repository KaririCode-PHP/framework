<?php

declare(strict_types=1);

namespace KaririCode\Framework\Integration\GraphQL;

use KaririCode\GraphQL\Core\Execution\ResolveInfo;

// ── Integration: GraphQLCall ─────────────────────────────────────────
// What a FlowResolver hands its FlowEdge: one resolution of a field.
// ─────────────────────────────────────────────────────────────────────

/**
 * What FlowResolver hands to its FlowEdge for one resolution of a field
 * of kariricode/graphql: the parent value, the field's arguments, coerced
 * and with their defaults, the request's context and the ResolveInfo. The
 * edge's decode closure reads the flow's input from it (ADR-016, ADR-023).
 *
 * Preconditions: the executor coerced the arguments against the schema.
 *
 * Thread-safety: immutable; one call per resolution.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Framework\Integration\GraphQL\GraphQLCall;
 * use KaririCode\GraphQL\Core\Definition\FieldDefinition;
 * use KaririCode\GraphQL\Core\Execution\ResolveInfo;
 * use KaririCode\GraphQL\Core\Language\Field;
 * use KaririCode\GraphQL\Core\Language\Operation;
 * use KaririCode\GraphQL\Core\Schema\Schema;
 * use KaririCode\GraphQL\Core\Type\ObjectType;
 * use KaririCode\GraphQL\Enum\OperationType;
 *
 * $orders = new ObjectType('Query', [new FieldDefinition('order', 'Int')]);
 * $info = new ResolveInfo(
 *     'order', [], $orders, $orders, ['order'], new Schema($orders),
 *     new Operation(OperationType::Query, [new Field('order')]), [], null,
 * );
 * $call = new GraphQLCall(source: null, arguments: ['quantity' => 2], context: null, info: $info);
 * $decode = static fn(GraphQLCall $call): array => $call->arguments;
 *
 * assert($decode($call) === ['quantity' => 2] && $call->info->fieldName === 'order');
 * ```
 *
 * References: ADR-016, ADR-023; GraphQL October 2021 §6.4.2.
 *
 * @see https://github.com/KaririCode-PHP/graphql
 *
 * @api
 */
final readonly class GraphQLCall
{
    /** @param array<string, mixed> $arguments */
    public function __construct(
        public mixed $source,
        public array $arguments,
        public mixed $context,
        public ResolveInfo $info,
    ) {}
}
