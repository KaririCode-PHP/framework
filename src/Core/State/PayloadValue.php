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

        return \is_scalar($value) || $value === null ? $value : self::branch(value: $value, depth: 0, fixed: false, remaining: $remaining);
    }

    /** @return array<array-key, mixed>|object */
    private static function branch(mixed $value, int $depth, bool $fixed, int &$remaining): array|object
    {
        if ($depth >= 64) {
            throw UnhashableDataException::unsafeValue();
        }
        if (!\is_array($value)) {
            return self::record(value: $value, depth: $depth, remaining: $remaining);
        }

        $remaining -= \count($value);
        if ($remaining < 0) {
            throw UnhashableDataException::unsafeValue();
        }

        $result = [];
        /** @var mixed $item Values are untrusted until inspected. */
        foreach ($value as $key => $item) {
            if ($fixed && ReflectionReference::fromArrayElement($value, $key) !== null) {
                throw UnhashableDataException::unsafeValue();
            }
            $result[$key] = \is_scalar($item) || $item === null ? $item : self::branch(value: $item, depth: $depth + 1, fixed: $fixed, remaining: $remaining);
        }

        return $result;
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
