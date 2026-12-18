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
 *     decode: static fn(GraphQLCall $call): array => $call->arguments['input'],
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
