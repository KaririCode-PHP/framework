<?php

declare(strict_types=1);

namespace KaririCode\Framework\Core\State;

use KaririCode\Framework\Exception\UnhashableDataException;
use ReflectionClass;
use ReflectionReference;

/**
 * Publishes a bounded value tree. Array cells are read by value to sever
 * external aliases. A DPO keeps its type and identity, so references in
 * its own fields must be refused instead. No user serialization runs here.
 *
 * Preconditions: input is untrusted until capture completes.
 * Thread-safety: each capture owns its traversal budget.
 * Side effects: none.
 * Example: PayloadValue::capture(['total' => 10]).
 * References: ARFA 1.3 §4.2.2 I1, ADR-015.
 *
 * @internal
 */
final class PayloadValue
{
    /** @return scalar|null|array<array-key, mixed>|object */
    public static function capture(mixed $value): int|float|string|bool|array|object|null
    {
        $remaining = 1_000_000;

        if (\is_scalar($value) || $value === null) {
            return $value;
        }
        if (!\is_array($value)) {
            return self::record(value: $value, depth: 0, remaining: $remaining);
        }

        return self::branch(value: $value, depth: 0, fixed: false, remaining: $remaining) ?? $value;
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>|null Changed arrays only.
     */
    private static function branch(array $value, int $depth, bool $fixed, int &$remaining): ?array
    {
        if ($depth >= 64) {
            throw UnhashableDataException::unsafeValue();
        }
        $remaining -= \count($value);
        if ($remaining < 0) {
            throw UnhashableDataException::unsafeValue();
        }

        $patch = self::replacements(value: $value, depth: $depth, fixed: $fixed, remaining: $remaining);
        if ($fixed && $patch !== []) {
            throw UnhashableDataException::unsafeValue();
        }

        // Replacing cells preserves key order and the next automatic index.
        // Writing through a copied reference would also mutate the caller.
        return $patch === [] ? null : \array_replace($value, $patch);
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function replacements(array $value, int $depth, bool $fixed, int &$remaining): array
    {
        $patch = [];
        /** @var mixed $item Values are untrusted until inspected. */
        foreach ($value as $key => $item) {
            $alias = ReflectionReference::fromArrayElement($value, $key) !== null;
            if (\is_array($item)) {
                $child = self::branch(value: $item, depth: $depth + 1, fixed: $fixed, remaining: $remaining);
                if ($alias || $child !== null) {
                    $patch[$key] = $child ?? $item;
                }
                continue;
            }
            $leaf = \is_scalar($item) || $item === null ? $item : self::record(value: $item, depth: $depth + 1, remaining: $remaining);
            if ($alias) {
                $patch[$key] = $leaf;
            }
        }

        return $patch;
    }

    private static function record(mixed $value, int $depth, int &$remaining): object
    {
        if (!\is_object($value)) {
            throw UnhashableDataException::unsafeValue();
        }

        $type = new ReflectionClass($value);
        if ($type->isUninitializedLazyObject($value)) {
            throw UnhashableDataException::unsafeValue();
        }
        self::checkRecord($type);
        $fields = \get_mangled_object_vars($value);
        if (\count($fields) !== \count($type->getProperties())) {
            throw UnhashableDataException::unsafeValue();
        }
        self::branch(value: $fields, depth: $depth, fixed: true, remaining: $remaining);

        return $value;
    }

    /** @param ReflectionClass<object> $type */
    private static function checkRecord(ReflectionClass $type): void
    {
        if (!$type->isUserDefined() || !$type->isFinal() || !$type->isReadOnly() || $type->getParentClass() !== false) {
            throw UnhashableDataException::unsafeValue();
        }
        foreach ($type->getMethods() as $method) {
            if (!$method->isConstructor()) {
                throw UnhashableDataException::unsafeValue();
            }
        }

        foreach ($type->getProperties() as $property) {
            if ($property->hasHooks()) {
                throw UnhashableDataException::unsafeValue();
            }
        }
    }
}
