<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class UnaryNode implements NodeInterface
{
    public function __construct(
        public string $operator,
        public NodeInterface $operand,
    ) {
    }

    public function label(): string
    {
        return $this->operator;
    }

    public function children(): array
    {
        return [$this->operand];
    }
}
