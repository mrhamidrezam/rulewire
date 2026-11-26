<?php

declare(strict_types=1);

namespace RuleWire\Ast;

final readonly class MemberAccessNode implements NodeInterface
{
    public function __construct(
        public NodeInterface $object,
        public string $property,
        public bool $optional = false,
    ) {
    }

    public function label(): string
    {
        $op = $this->optional ? '?.' : '.';
        return $this->renderPath() ?? ($op . $this->property);
    }

    public function renderPath(): ?string
    {
        $base = match (true) {
            $this->object instanceof IdentifierNode => $this->object->name,
            $this->object instanceof MemberAccessNode => $this->object->renderPath(),
            default => null,
        };

        if ($base === null) {
            return null;
        }

        return $base . ($this->optional ? '?.' : '.') . $this->property;
    }

    public function children(): array
    {
        return [$this->object];
    }
}
