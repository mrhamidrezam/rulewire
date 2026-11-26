<?php

declare(strict_types=1);

namespace RuleWire;

use ArrayAccess;
use BackedEnum;
use RuleWire\Exceptions\EvaluationException;
use UnitEnum;

/**
 * Safely resolves properties and indices across arrays, ArrayAccess, Enums, and object properties.
 * Never invokes arbitrary methods to preserve strict sandboxing.
 */
final class VariableResolver
{
    public function __construct(
        private readonly bool $strictUndefined = false,
    ) {
    }

    /**
     * Resolve a top-level variable name from context.
     *
     * @param array<string, mixed> $context
     */
    public function resolveRoot(array $context, string $name): mixed
    {
        if (!array_key_exists($name, $context)) {
            if ($this->strictUndefined) {
                throw new EvaluationException(sprintf("Undefined context variable '%s'.", $name));
            }
            return null;
        }

        return $context[$name];
    }

    /**
     * Resolve a member property on a target value.
     */
    public function resolveMember(mixed $target, string $property, bool $optional): mixed
    {
        if ($target === null) {
            if ($optional || !$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf("Cannot access property '%s' on null value.", $property));
        }

        if (is_array($target)) {
            if (array_key_exists($property, $target)) {
                return $target[$property];
            }
            if ($optional || !$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf("Undefined array key '%s'.", $property));
        }

        if ($target instanceof ArrayAccess) {
            if ($target->offsetExists($property)) {
                return $target->offsetGet($property);
            }
            if ($optional || !$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf("Undefined key '%s' on ArrayAccess target.", $property));
        }

        if ($target instanceof BackedEnum && $property === 'value') {
            return $target->value;
        }

        if ($target instanceof UnitEnum && $property === 'name') {
            return $target->name;
        }

        if (is_object($target)) {
            $vars = get_object_vars($target);
            if (array_key_exists($property, $vars)) {
                return $vars[$property];
            }
            // Also check PHP 8.4 virtual properties / property hooks via property_exists + reflection visibility check
            if (property_exists($target, $property)) {
                $ref = new \ReflectionProperty($target, $property);
                if ($ref->isPublic()) {
                    return $target->{$property};
                }
            }
            if ($optional || !$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(
                sprintf("Undefined or inaccessible public property '%s' on %s.", $property, $target::class)
            );
        }

        if ($optional || !$this->strictUndefined) {
            return null;
        }

        throw new EvaluationException(
            sprintf("Cannot read property '%s' on scalar type %s.", $property, get_debug_type($target))
        );
    }

    /**
     * Resolve an indexed lookup (`target[index]`) on an array, ArrayAccess, or string.
     */
    public function resolveIndex(mixed $target, mixed $index): mixed
    {
        if ($target === null) {
            if (!$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException('Cannot index into null value.');
        }

        if (!is_int($index) && !is_string($index)) {
            throw new EvaluationException(
                sprintf('Index key must be int or string, got %s.', get_debug_type($index))
            );
        }

        if (is_array($target)) {
            if (array_key_exists($index, $target)) {
                return $target[$index];
            }
            if (!$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf("Undefined index '%s' in array.", (string) $index));
        }

        if ($target instanceof ArrayAccess) {
            if ($target->offsetExists($index)) {
                return $target->offsetGet($index);
            }
            if (!$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf("Undefined index '%s' on ArrayAccess.", (string) $index));
        }

        if (is_string($target) && is_int($index)) {
            $len = mb_strlen($target);
            $actualIdx = $index < 0 ? $len + $index : $index;
            if ($actualIdx >= 0 && $actualIdx < $len) {
                return mb_substr($target, $actualIdx, 1);
            }
            if (!$this->strictUndefined) {
                return null;
            }
            throw new EvaluationException(sprintf('String index %d out of bounds (length %d).', $index, $len));
        }

        throw new EvaluationException(
            sprintf('Cannot apply index operator on type %s.', get_debug_type($target))
        );
    }
}
