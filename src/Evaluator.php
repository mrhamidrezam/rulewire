<?php

declare(strict_types=1);

namespace RuleWire;

use RuleWire\Ast\ArrayNode;
use RuleWire\Ast\BinaryNode;
use RuleWire\Ast\FunctionCallNode;
use RuleWire\Ast\IdentifierNode;
use RuleWire\Ast\IndexAccessNode;
use RuleWire\Ast\LiteralNode;
use RuleWire\Ast\MemberAccessNode;
use RuleWire\Ast\NodeInterface;
use RuleWire\Ast\TernaryNode;
use RuleWire\Ast\UnaryNode;
use RuleWire\Exceptions\EvaluationException;

/**
 * Deterministic sandboxed AST evaluator with short-circuiting and explainability trace generation.
 */
final class Evaluator
{
    private const int MAX_REGEX_LENGTH = 512;

    public function __construct(
        private readonly VariableResolver $resolver,
        private readonly FunctionRegistry $functions,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function evaluate(NodeInterface $ast, array $context = [], bool $withTrace = false): EvaluationResult
    {
        $start = hrtime(true);
        $counter = 0;

        if ($withTrace) {
            [$value, $trace] = $this->evalNodeWithTrace($ast, $context, $counter);
        } else {
            $value = $this->evalNode($ast, $context);
            $trace = null;
        }

        $elapsedMicros = (hrtime(true) - $start) / 1000.0;

        return new EvaluationResult(
            expression: $ast->label(),
            value: $value,
            durationMicros: round($elapsedMicros, 3),
            trace: $trace,
        );
    }

    /**
     * Fast-path evaluation without trace object allocation.
     *
     * @param array<string, mixed> $context
     */
    private function evalNode(NodeInterface $node, array $context): mixed
    {
        return match (true) {
            $node instanceof LiteralNode => $node->value,
            $node instanceof IdentifierNode => $this->resolver->resolveRoot($context, $node->name),
            $node instanceof ArrayNode => array_map(
                fn(NodeInterface $el): mixed => $this->evalNode($el, $context),
                $node->elements,
            ),
            $node instanceof MemberAccessNode => $this->resolver->resolveMember(
                $this->evalNode($node->object, $context),
                $node->property,
                $node->optional,
            ),
            $node instanceof IndexAccessNode => $this->resolver->resolveIndex(
                $this->evalNode($node->target, $context),
                $this->evalNode($node->index, $context),
            ),
            $node instanceof UnaryNode => $this->applyUnary(
                $node->operator,
                $this->evalNode($node->operand, $context),
            ),
            $node instanceof FunctionCallNode => $this->functions->call(
                $node->name,
                array_map(fn(NodeInterface $arg): mixed => $this->evalNode($arg, $context), $node->arguments),
            ),
            $node instanceof TernaryNode => $this->evalNode($node->condition, $context)
                ? $this->evalNode($node->whenTrue, $context)
                : $this->evalNode($node->whenFalse, $context),
            $node instanceof BinaryNode => $this->evalBinary($node, $context),
            default => throw new EvaluationException(sprintf('Unsupported AST node class: %s.', $node::class)),
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    private function evalBinary(BinaryNode $node, array $context): mixed
    {
        // Short-circuit logical operators and null-coalesce first
        if ($node->operator === '&&') {
            $left = $this->evalNode($node->left, $context);
            return ((bool) $left) && ((bool) $this->evalNode($node->right, $context));
        }

        if ($node->operator === '||') {
            $left = $this->evalNode($node->left, $context);
            return ((bool) $left) || ((bool) $this->evalNode($node->right, $context));
        }

        if ($node->operator === '??') {
            $left = $this->evalNode($node->left, $context);
            return $left !== null ? $left : $this->evalNode($node->right, $context);
        }

        $left = $this->evalNode($node->left, $context);
        $right = $this->evalNode($node->right, $context);

        return $this->applyBinary($node->operator, $left, $right);
    }

    /**
     * Full trace-recording evaluation matching pre-order AST node numbering (`n0`, `n1`, ...).
     *
     * @param array<string, mixed> $context
     * @return array{0: mixed, 1: TraceNode}
     */
    private function evalNodeWithTrace(NodeInterface $node, array $context, int &$counter): array
    {
        $nodeId = 'n' . ($counter++);

        if ($node instanceof LiteralNode) {
            return [$node->value, new TraceNode($nodeId, $node->label(), $node->value)];
        }

        if ($node instanceof IdentifierNode) {
            $val = $this->resolver->resolveRoot($context, $node->name);
            return [$val, new TraceNode($nodeId, $node->name, $val)];
        }

        if ($node instanceof ArrayNode) {
            $values = [];
            $childTraces = [];
            foreach ($node->elements as $el) {
                [$v, $t] = $this->evalNodeWithTrace($el, $context, $counter);
                $values[] = $v;
                $childTraces[] = $t;
            }
            return [$values, new TraceNode($nodeId, $node->label(), $values, false, $childTraces)];
        }

        if ($node instanceof MemberAccessNode) {
            [$target, $objTrace] = $this->evalNodeWithTrace($node->object, $context, $counter);
            $val = $this->resolver->resolveMember($target, $node->property, $node->optional);
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, [$objTrace])];
        }

        if ($node instanceof IndexAccessNode) {
            [$target, $targetTrace] = $this->evalNodeWithTrace($node->target, $context, $counter);
            [$index, $idxTrace] = $this->evalNodeWithTrace($node->index, $context, $counter);
            $val = $this->resolver->resolveIndex($target, $index);
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, [$targetTrace, $idxTrace])];
        }

        if ($node instanceof UnaryNode) {
            [$operand, $opTrace] = $this->evalNodeWithTrace($node->operand, $context, $counter);
            $val = $this->applyUnary($node->operator, $operand);
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, [$opTrace])];
        }

        if ($node instanceof FunctionCallNode) {
            $args = [];
            $argTraces = [];
            foreach ($node->arguments as $arg) {
                [$v, $t] = $this->evalNodeWithTrace($arg, $context, $counter);
                $args[] = $v;
                $argTraces[] = $t;
            }
            $val = $this->functions->call($node->name, $args);
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, $argTraces)];
        }

        if ($node instanceof TernaryNode) {
            [$cond, $condTrace] = $this->evalNodeWithTrace($node->condition, $context, $counter);
            if ((bool) $cond) {
                [$val, $trueTrace] = $this->evalNodeWithTrace($node->whenTrue, $context, $counter);
                $falseTrace = $this->buildSkippedTrace($node->whenFalse, $counter);
            } else {
                $trueTrace = $this->buildSkippedTrace($node->whenTrue, $counter);
                [$val, $falseTrace] = $this->evalNodeWithTrace($node->whenFalse, $context, $counter);
            }
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, [$condTrace, $trueTrace, $falseTrace])];
        }

        if ($node instanceof BinaryNode) {
            if ($node->operator === '&&') {
                [$left, $leftTrace] = $this->evalNodeWithTrace($node->left, $context, $counter);
                if (!((bool) $left)) {
                    $rightTrace = $this->buildSkippedTrace($node->right, $counter);
                    return [false, new TraceNode($nodeId, '&&', false, false, [$leftTrace, $rightTrace])];
                }
                [$right, $rightTrace] = $this->evalNodeWithTrace($node->right, $context, $counter);
                $val = (bool) $right;
                return [$val, new TraceNode($nodeId, '&&', $val, false, [$leftTrace, $rightTrace])];
            }

            if ($node->operator === '||') {
                [$left, $leftTrace] = $this->evalNodeWithTrace($node->left, $context, $counter);
                if ((bool) $left) {
                    $rightTrace = $this->buildSkippedTrace($node->right, $counter);
                    return [true, new TraceNode($nodeId, '||', true, false, [$leftTrace, $rightTrace])];
                }
                [$right, $rightTrace] = $this->evalNodeWithTrace($node->right, $context, $counter);
                $val = (bool) $right;
                return [$val, new TraceNode($nodeId, '||', $val, false, [$leftTrace, $rightTrace])];
            }

            if ($node->operator === '??') {
                [$left, $leftTrace] = $this->evalNodeWithTrace($node->left, $context, $counter);
                if ($left !== null) {
                    $rightTrace = $this->buildSkippedTrace($node->right, $counter);
                    return [$left, new TraceNode($nodeId, '??', $left, false, [$leftTrace, $rightTrace])];
                }
                [$right, $rightTrace] = $this->evalNodeWithTrace($node->right, $context, $counter);
                return [$right, new TraceNode($nodeId, '??', $right, false, [$leftTrace, $rightTrace])];
            }

            [$left, $leftTrace] = $this->evalNodeWithTrace($node->left, $context, $counter);
            [$right, $rightTrace] = $this->evalNodeWithTrace($node->right, $context, $counter);
            $val = $this->applyBinary($node->operator, $left, $right);
            return [$val, new TraceNode($nodeId, $node->label(), $val, false, [$leftTrace, $rightTrace])];
        }

        throw new EvaluationException(sprintf('Unsupported AST node class: %s.', $node::class));
    }

    private function buildSkippedTrace(NodeInterface $node, int &$counter): TraceNode
    {
        $nodeId = 'n' . ($counter++);
        $childTraces = [];
        foreach ($node->children() as $child) {
            $childTraces[] = $this->buildSkippedTrace($child, $counter);
        }
        return new TraceNode($nodeId, $node->label(), null, true, $childTraces);
    }

    private function applyUnary(string $operator, mixed $value): mixed
    {
        return match ($operator) {
            '!' => !((bool) $value),
            '-' => $this->assertNumeric($value, 'unary -') * -1,
            '+' => $this->assertNumeric($value, 'unary +') + 0,
            default => throw new EvaluationException(sprintf("Unknown unary operator '%s'.", $operator)),
        };
    }

    private function applyBinary(string $operator, mixed $left, mixed $right): mixed
    {
        return match ($operator) {
            '+' => $this->assertNumeric($left, '+') + $this->assertNumeric($right, '+'),
            '-' => $this->assertNumeric($left, '-') - $this->assertNumeric($right, '-'),
            '*' => $this->assertNumeric($left, '*') * $this->assertNumeric($right, '*'),
            '/' => $this->divide($left, $right),
            '%' => $this->modulo($left, $right),
            '~' => $this->stringify($left) . $this->stringify($right),
            '==' => $left == $right,
            '===' => $left === $right,
            '!=' => $left != $right,
            '!==' => $left !== $right,
            '<' => $this->compare($left, $right) < 0,
            '<=' => $this->compare($left, $right) <= 0,
            '>' => $this->compare($left, $right) > 0,
            '>=' => $this->compare($left, $right) >= 0,
            'in' => $this->evalIn($left, $right),
            'not in' => !$this->evalIn($left, $right),
            'contains' => $this->evalContains($left, $right),
            'starts_with' => is_string($left) && str_starts_with($left, $this->stringify($right)),
            'ends_with' => is_string($left) && str_ends_with($left, $this->stringify($right)),
            'matches' => $this->evalMatches($left, $right),
            default => throw new EvaluationException(sprintf("Unknown binary operator '%s'.", $operator)),
        };
    }

    private function assertNumeric(mixed $val, string $context): int|float
    {
        if (is_int($val) || is_float($val)) {
            return $val;
        }
        throw new EvaluationException(sprintf("Operator '%s' expects numeric operands, got %s.", $context, get_debug_type($val)));
    }

    private function divide(mixed $left, mixed $right): int|float
    {
        $a = $this->assertNumeric($left, '/');
        $b = $this->assertNumeric($right, '/');
        if ($b == 0) {
            throw new EvaluationException('Division by zero in expression.');
        }
        return $a / $b;
    }

    private function modulo(mixed $left, mixed $right): int
    {
        $a = $this->assertNumeric($left, '%');
        $b = $this->assertNumeric($right, '%');
        if ((int) $b === 0) {
            throw new EvaluationException('Modulo by zero in expression.');
        }
        return ((int) $a) % ((int) $b);
    }

    private function stringify(mixed $val): string
    {
        return match (true) {
            $val === null => '',
            is_bool($val) => $val ? 'true' : 'false',
            is_scalar($val) => (string) $val,
            default => throw new EvaluationException(sprintf('Cannot convert %s to string.', get_debug_type($val))),
        };
    }

    private function compare(mixed $left, mixed $right): int
    {
        if ((is_int($left) || is_float($left)) && (is_int($right) || is_float($right))) {
            return $left <=> $right;
        }
        if (is_string($left) && is_string($right)) {
            return $left <=> $right;
        }
        if ($left === null || $right === null) {
            throw new EvaluationException('Cannot perform ordered comparison (<, <=, >, >=) against null.');
        }
        throw new EvaluationException(
            sprintf('Incompatible operand types for ordered comparison: %s vs %s.', get_debug_type($left), get_debug_type($right))
        );
    }

    private function evalIn(mixed $needle, mixed $haystack): bool
    {
        if (is_array($haystack)) {
            return in_array($needle, $haystack, false);
        }
        if (is_string($haystack)) {
            return is_string($needle) && str_contains($haystack, $needle);
        }
        throw new EvaluationException(
            sprintf("Right operand of 'in' must be array or string, got %s.", get_debug_type($haystack))
        );
    }

    private function evalContains(mixed $haystack, mixed $needle): bool
    {
        if (is_array($haystack)) {
            return in_array($needle, $haystack, false);
        }
        if (is_string($haystack)) {
            return str_contains($haystack, $this->stringify($needle));
        }
        return false;
    }

    private function evalMatches(mixed $subject, mixed $pattern): bool
    {
        if (!is_string($subject)) {
            return false;
        }
        if (!is_string($pattern)) {
            throw new EvaluationException(sprintf("Regex pattern for 'matches' must be a string, got %s.", get_debug_type($pattern)));
        }
        if (strlen($pattern) > self::MAX_REGEX_LENGTH) {
            throw new EvaluationException(sprintf('Regex pattern exceeds safe maximum length (%d bytes).', self::MAX_REGEX_LENGTH));
        }

        // Apply strict backtrack limit to mitigate catastrophic backtracking (ReDoS)
        $prevLimit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', '10000');

        set_error_handler(static fn(): bool => true);
        try {
            $matched = preg_match($pattern, $subject);
        } finally {
            restore_error_handler();
            if ($prevLimit !== false) {
                ini_set('pcre.backtrack_limit', $prevLimit);
            }
        }

        if ($matched === false) {
            $errCode = preg_last_error();
            if ($errCode === PREG_BACKTRACK_LIMIT_ERROR) {
                throw new EvaluationException('Regex evaluation aborted: exceeded backtrack safety limit.');
            }
            throw new EvaluationException(sprintf("Invalid regular expression '%s': %s.", $pattern, preg_last_error_msg()));
        }

        return $matched === 1;
    }
}
