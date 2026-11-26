<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class IdentifierNode implements NodeInterface
{
    public function __construct(
        public string $name,
    ) {
    }

    public function label(): string
    {
        return $this->name;
    }

    public function children(): array
    {
        return [];
    }
}
