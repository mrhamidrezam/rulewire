<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class LiteralNode implements NodeInterface
{
    public function __construct(
        public int|float|string|bool|null $value,
    ) {
    }

    public function label(): string
    {
        return match (true) {
            is_null($this->value) => 'null',
            is_bool($this->value) => $this->value ? 'true' : 'false',
            is_string($this->value) => sprintf("'%s'", addslashes($this->value)),
            default => (string) $this->value,
        };
    }

    public function children(): array
    {
        return [];
    }
}
