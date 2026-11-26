<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class BinaryNode implements NodeInterface
{
    public function __construct(
        public string $operator,
        public NodeInterface $left,
        public NodeInterface $right,
    ) {
    }

    public function label(): string
    {
        return $this->operator;
    }

    public function children(): array
    {
        return [$this->left, $this->right];
    }
}
