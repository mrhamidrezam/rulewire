<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class FunctionCallNode implements NodeInterface
{
    /**
     * @param list<NodeInterface> $arguments
     */
    public function __construct(
        public string $name,
        public array $arguments,
    ) {
    }

    public function label(): string
    {
        return $this->name . '()';
    }

    public function children(): array
    {
        return $this->arguments;
    }
}
