<?php

declare(strict_types=1);

namespace RuleWire;

use RuleWire\Exceptions\EvaluationException;
use RuleWire\Exceptions\UnknownFunctionException;

/**
 * Strict allowlist registry for safe built-in and custom domain functions.
 */
final class FunctionRegistry
{
    /** @var array<string, callable(mixed ...): mixed> */
    private array $functions = [];

    private function __construct()
    {
    }

    public static function createDefault(): self
    {
        $registry = new self();

        $registry->register('len', static function (mixed $value): int {
            if (is_string($value)) {
                return mb_strlen($value);
            }
            if (is_array($value)) {
                return count($value);
            }
            if ($value instanceof \Countable) {
                return $value->count();
            }
            if ($value === null) {
                return 0;
            }
            throw new EvaluationException(sprintf('len() expects string, array, or Countable; got %s.', get_debug_type($value)));
        });

        $registry->register('lower', static fn(mixed $val): string => mb_strtolower((string) $val));
        $registry->register('upper', static fn(mixed $val): string => mb_strtoupper((string) $val));
        $registry->register('trim', static fn(mixed $val): string => trim((string) $val));

        $registry->register('abs', static function (mixed $val): int|float {
            self::assertNumeric($val, 'abs');
            return abs($val + 0);
        });

        $registry->register('min', static function (mixed ...$args): mixed {
            if ($args === []) {
                throw new EvaluationException('min() requires at least 1 argument.');
            }
            if (count($args) === 1 && is_array($args[0])) {
                if ($args[0] === []) {
                    throw new EvaluationException('min() received an empty array.');
                }
                return min($args[0]);
            }
            return min(...$args);
        });

        $registry->register('max', static function (mixed ...$args): mixed {
            if ($args === []) {
                throw new EvaluationException('max() requires at least 1 argument.');
            }
            if (count($args) === 1 && is_array($args[0])) {
                if ($args[0] === []) {
                    throw new EvaluationException('max() received an empty array.');
                }
                return max($args[0]);
            }
            return max(...$args);
        });

        $registry->register('round', static function (mixed $val, int $precision = 0): float {
            self::assertNumeric($val, 'round');
            return round((float) $val, $precision);
        });

        $registry->register('floor', static function (mixed $val): float {
            self::assertNumeric($val, 'floor');
            return floor((float) $val);
        });

        $registry->register('ceil', static function (mixed $val): float {
            self::assertNumeric($val, 'ceil');
            return ceil((float) $val);
        });

        $registry->register('contains', static function (mixed $haystack, mixed $needle): bool {
            if (is_array($haystack)) {
                return in_array($needle, $haystack, false);
            }
            if (is_string($haystack)) {
                return str_contains($haystack, (string) $needle);
            }
            return false;
        });

        $registry->register('starts_with', static function (mixed $haystack, mixed $prefix): bool {
            return is_string($haystack) && str_starts_with($haystack, (string) $prefix);
        });

        $registry->register('ends_with', static function (mixed $haystack, mixed $suffix): bool {
            return is_string($haystack) && str_ends_with($haystack, (string) $suffix);
        });

        $registry->register('in_range', static function (mixed $value, mixed $min, mixed $max): bool {
            self::assertNumeric($value, 'in_range');
            self::assertNumeric($min, 'in_range');
            self::assertNumeric($max, 'in_range');
            return $value >= $min && $value <= $max;
        });

        $registry->register('has_key', static function (mixed $array, mixed $key): bool {
            if (!is_array($array)) {
                return false;
            }
            if (!is_int($key) && !is_string($key)) {
                return false;
            }
            return array_key_exists($key, $array);
        });

        $registry->register('intersects', static function (mixed $a, mixed $b): bool {
            if (!is_array($a) || !is_array($b)) {
                return false;
            }
            return array_any($a, static fn(mixed $item): bool => in_array($item, $b, true));
        });

        $registry->register('subset', static function (mixed $sub, mixed $superset): bool {
            if (!is_array($sub) || !is_array($superset)) {
                return false;
            }
            return array_all($sub, static fn(mixed $item): bool => in_array($item, $superset, true));
        });

        $registry->register('coalesce', static function (mixed ...$args): mixed {
            return array_find($args, static fn(mixed $v): bool => $v !== null);
        });

        return $registry;
    }

    public static function empty(): self
    {
        return new self();
    }

    /**
     * @param callable(mixed ...): mixed $handler
     */
    public function register(string $name, callable $handler): self
    {
        $normalized = strtolower(trim($name));
        if ($normalized === '') {
            throw new \InvalidArgumentException('Function name cannot be empty.');
        }
        $this->functions[$normalized] = $handler;
        return $this;
    }

    public function has(string $name): bool
    {
        return array_key_exists(strtolower($name), $this->functions);
    }

    /**
     * @param list<mixed> $arguments
     */
    public function call(string $name, array $arguments): mixed
    {
        $key = strtolower($name);
        if (!array_key_exists($key, $this->functions)) {
            throw new UnknownFunctionException(
                sprintf("Function '%s()' is not registered in the RuleWire sandbox allowlist.", $name)
            );
        }

        return ($this->functions[$key])(...$arguments);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->functions);
    }

    private static function assertNumeric(mixed $val, string $fnName): void
    {
        if (!is_int($val) && !is_float($val)) {
            throw new EvaluationException(sprintf('%s() expects numeric argument, got %s.', $fnName, get_debug_type($val)));
        }
    }
}
