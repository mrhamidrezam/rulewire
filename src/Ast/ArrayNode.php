<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class ArrayNode implements NodeInterface
{
    /**
     * @param list<NodeInterface> $elements
     */
    public function __construct(
        public array $elements,
    ) {
    }

    public function label(): string
    {
        return sprintf('[...%d]', count($this->elements));
    }

    public function children(): array
    {
        return $this->elements;
    }
}
