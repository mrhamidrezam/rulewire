<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class TernaryNode implements NodeInterface
{
    public function __construct(
        public NodeInterface $condition,
        public NodeInterface $whenTrue,
        public NodeInterface $whenFalse,
    ) {
    }

    public function label(): string
    {
        return '?:';
    }

    public function children(): array
    {
        return [$this->condition, $this->whenTrue, $this->whenFalse];
    }
}
