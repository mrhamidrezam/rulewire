<?php

declare(strict_types=1);

namespace RuleWire;

use RuleWire\Ast\FunctionCallNode;
use RuleWire\Ast\IdentifierNode;
use RuleWire\Ast\IndexAccessNode;
use RuleWire\Ast\LiteralNode;
use RuleWire\Ast\MemberAccessNode;
use RuleWire\Ast\NodeInterface;
use RuleWire\Exceptions\UnknownFunctionException;
use RuleWire\Exporters\DotExporter;
use RuleWire\Exporters\MermaidExporter;

/**
 * Compiled, reusable expression AST ready for fast evaluation, static analysis, and visualization.
 */
final class CompiledRule
{
    /** @var list<string>|null */
    private ?array $cachedVariables = null;

    /** @var list<string>|null */
    private ?array $cachedFunctions = null;

    /**
     * Statically extracted variable dependency paths (cached via PHP 8.4 property hook).
     *
     * @var list<string>
     */
    public array $variables {
        get => $this->cachedVariables ??= $this->collectVariables();
    }

    /**
     * Statically extracted function call names (cached via PHP 8.4 property hook).
     *
     * @var list<string>
     */
    public array $functions {
        get => $this->cachedFunctions ??= $this->collectFunctions();
    }

    public function __construct(
        public private(set) string $source,
        public private(set) NodeInterface $ast,
        public private(set) int $nodeCount,
        public private(set) int $astDepth,
        private readonly FunctionRegistry $registry,
        private readonly bool $strictUndefined = false,
    ) {
    }

    /**
     * Evaluate expression quickly and return raw value.
     *
     * @param array<string, mixed> $context
     */
    public function evaluate(array $context = []): mixed
    {
        return $this->createEvaluator()->evaluate($this->ast, $context, false)->value;
    }

    /**
     * Evaluate expression as boolean predicate.
     *
     * @param array<string, mixed> $context
     */
    public function matches(array $context = []): bool
    {
        return (bool) $this->evaluate($context);
    }

    /**
     * Evaluate expression and capture full AST explainability trace.
     *
     * @param array<string, mixed> $context
     */
    public function evaluateWithTrace(array $context = []): EvaluationResult
    {
        return $this->createEvaluator()->evaluate($this->ast, $context, true);
    }

    /**
     * Statically validate that every function call in the AST exists in the registry.
     */
    public function validateFunctions(): void
    {
        foreach ($this->functions as $fnName) {
            if (!$this->registry->has($fnName)) {
                throw new UnknownFunctionException(
                    sprintf("Expression references unregistered function '%s()'.", $fnName)
                );
            }
        }
    }

    public function toMermaid(?EvaluationResult $result = null): string
    {
        return (new MermaidExporter())->export($this->ast, $result?->trace);
    }

    public function toDot(string $graphName = 'RuleWireAST'): string
    {
        return (new DotExporter())->export($this->ast, $graphName);
    }

    private function createEvaluator(): Evaluator
    {
        return new Evaluator(
            new VariableResolver($this->strictUndefined),
            $this->registry,
        );
    }

    /**
     * @return list<string>
     */
    private function collectVariables(): array
    {
        $vars = [];
        $this->walkForVariables($this->ast, $vars);
        $unique = array_values(array_unique($vars));
        sort($unique);
        return $unique;
    }

    /**
     * @param list<string> $vars
     */
    private function walkForVariables(NodeInterface $node, array &$vars): void
    {
        $staticPath = $this->renderStaticPath($node);
        if ($staticPath !== null) {
            $vars[] = $staticPath;
            return;
        }

        foreach ($node->children() as $child) {
            $this->walkForVariables($child, $vars);
        }
    }

    private function renderStaticPath(NodeInterface $node): ?string
    {
        if ($node instanceof IdentifierNode) {
            return $node->name;
        }

        if ($node instanceof MemberAccessNode) {
            $parent = $this->renderStaticPath($node->object);
            return $parent === null ? null : $parent . ($node->optional ? '?.' : '.') . $node->property;
        }

        if ($node instanceof IndexAccessNode && $node->index instanceof LiteralNode) {
            $parent = $this->renderStaticPath($node->target);
            if ($parent === null) {
                return null;
            }
            $idx = is_string($node->index->value)
                ? sprintf("'%s'", $node->index->value)
                : (string) $node->index->value;
            return sprintf('%s[%s]', $parent, $idx);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function collectFunctions(): array
    {
        $fns = [];
        $this->walkForFunctions($this->ast, $fns);
        $unique = array_values(array_unique($fns));
        sort($unique);
        return $unique;
    }

    /**
     * @param list<string> $fns
     */
    private function walkForFunctions(NodeInterface $node, array &$fns): void
    {
        if ($node instanceof FunctionCallNode) {
            $fns[] = strtolower($node->name);
        }

        foreach ($node->children() as $child) {
            $this->walkForFunctions($child, $fns);
        }
    }
}
