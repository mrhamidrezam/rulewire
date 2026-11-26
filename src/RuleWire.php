<?php

declare(strict_types=1);

namespace RuleWire;

use RuleWire\Lexer\Lexer;
use RuleWire\Parser\Parser;
use RuleWire\Policy\RuleSet;
use RuleWire\Policy\RuleStrategy;

/**
 * Primary facade for compiling, validating, evaluating, and tracing sandboxed expressions in PHP 8.4+.
 */
final class RuleWire
{
    /** @var array<string, CompiledRule> */
    private array $compiledCache = [];

    private function __construct(
        private readonly FunctionRegistry $registry,
        private readonly bool $strictUndefined,
        private readonly int $maxLength,
        private readonly int $maxDepth,
        private readonly int $maxNodes,
        private readonly bool $cacheCompiled,
    ) {
    }

    public static function create(
        bool $strictUndefined = false,
        int $maxLength = 4096,
        int $maxDepth = 64,
        int $maxNodes = 512,
        bool $cacheCompiled = true,
    ): self {
        return new self(
            registry: FunctionRegistry::createDefault(),
            strictUndefined: $strictUndefined,
            maxLength: $maxLength,
            maxDepth: $maxDepth,
            maxNodes: $maxNodes,
            cacheCompiled: $cacheCompiled,
        );
    }

    public static function minimal(bool $strictUndefined = false): self
    {
        return new self(
            registry: FunctionRegistry::empty(),
            strictUndefined: $strictUndefined,
            maxLength: 4096,
            maxDepth: 64,
            maxNodes: 512,
            cacheCompiled: true,
        );
    }

    /**
     * @param callable(mixed ...): mixed $handler
     */
    public function registerFunction(string $name, callable $handler): self
    {
        $this->registry->register($name, $handler);
        return $this;
    }

    public function getRegistry(): FunctionRegistry
    {
        return $this->registry;
    }

    /**
     * Lex and parse an expression into a reusable AST.
     */
    public function compile(string $expression): CompiledRule
    {
        if ($this->cacheCompiled && isset($this->compiledCache[$expression])) {
            return $this->compiledCache[$expression];
        }

        $tokens = (new Lexer($this->maxLength))->tokenize($expression);
        $parsed = (new Parser($this->maxDepth, $this->maxNodes))->parse($tokens);

        $compiled = new CompiledRule(
            source: $expression,
            ast: $parsed->ast,
            nodeCount: $parsed->nodeCount,
            astDepth: $parsed->maxDepth,
            registry: $this->registry,
            strictUndefined: $this->strictUndefined,
        );

        if ($this->cacheCompiled) {
            $this->compiledCache[$expression] = $compiled;
        }

        return $compiled;
    }

    /**
     * Validate syntax, complexity budgets, and registered function names without evaluating.
     */
    public function validate(string $expression): CompiledRule
    {
        $compiled = $this->compile($expression);
        $compiled->validateFunctions();
        return $compiled;
    }

    /**
     * Statically inspect all variable paths referenced by an expression.
     *
     * @return list<string>
     */
    public function extractVariables(string $expression): array
    {
        return $this->compile($expression)->variables;
    }

    /**
     * Evaluate an expression against context and return raw value.
     *
     * @param array<string, mixed> $context
     */
    public function evaluate(string $expression, array $context = []): mixed
    {
        return $this->compile($expression)->evaluate($context);
    }

    /**
     * Evaluate an expression as a boolean predicate.
     *
     * @param array<string, mixed> $context
     */
    public function matches(string $expression, array $context = []): bool
    {
        return $this->compile($expression)->matches($context);
    }

    /**
     * Evaluate an expression with a full AST explainability trace.
     *
     * @param array<string, mixed> $context
     */
    public function evaluateWithTrace(string $expression, array $context = []): EvaluationResult
    {
        return $this->compile($expression)->evaluateWithTrace($context);
    }

    /**
     * Fast-path evaluation of a pre-compiled rule returning an EvaluationResult without trace tree overhead.
     *
     * @param array<string, mixed> $context
     */
    public function evaluateResult(CompiledRule $compiled, array $context = []): EvaluationResult
    {
        $evaluator = new Evaluator(
            new VariableResolver($this->strictUndefined),
            $this->registry,
        );
        return $evaluator->evaluate($compiled->ast, $context, false);
    }

    /**
     * Create a multi-rule policy evaluator bound to this engine's sandbox and functions.
     */
    public function createRuleSet(RuleStrategy $strategy = RuleStrategy::FirstMatch): RuleSet
    {
        return new RuleSet($this, $strategy);
    }
}
