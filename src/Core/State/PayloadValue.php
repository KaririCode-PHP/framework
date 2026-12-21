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

        if (\extension_loaded('kariricode_payload') && \KaririCode\Native\PayloadScannerV1::accepts($value)) {
            return $value;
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
        $remaining -= \count($value);
        if ($remaining < 0 || $depth >= 64) {
            throw UnhashableDataException::unsafeValue();
        }

        $patch = [];
        /** @var mixed $item Values are untrusted until inspected. */
        foreach ($value as $key => $item) {
            if (\is_array($item)) {
                $child = self::branch(value: $item, depth: $depth + 1, fixed: $fixed, remaining: $remaining);
                if ($child !== null) {
                    $patch[$key] = $child;
                } elseif (ReflectionReference::fromArrayElement($value, $key) !== null) {
                    $patch[$key] = $item;
                }
                continue;
            }

            $leaf = \is_scalar($item) || $item === null ? $item : self::record(value: $item, depth: $depth + 1, remaining: $remaining);
            if (ReflectionReference::fromArrayElement($value, $key) !== null) {
                $patch[$key] = $leaf;
            }
        }

        return self::replace(value: $value, patch: $patch, fixed: $fixed);
    }

    /**
     * @param array<array-key, mixed> $value
     * @param array<array-key, mixed> $patch
     *
     * @return array<array-key, mixed>|null
     */
    private static function replace(array $value, array $patch, bool $fixed): ?array
    {
        if ($patch === []) {
            return null;
        }
        if ($fixed) {
            throw UnhashableDataException::unsafeValue();
        }

        // Preserve iteration order and the next append key without writing through aliases.
        return \array_replace($value, $patch);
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
