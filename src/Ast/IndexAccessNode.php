<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class IndexAccessNode implements NodeInterface
{
    public function __construct(
        public NodeInterface $target,
        public NodeInterface $index,
    ) {
    }

    public function label(): string
    {
        return sprintf('[%s]', $this->index->label());
    }

    public function children(): array
    {
        return [$this->target, $this->index];
    }
}
