<?php

declare(strict_types=1);

namespace RuleWire\Ast;

/**
 * Contract for all immutable AST nodes in RuleWire.
 */
interface NodeInterface
{
    public function label(): string;

    /**
     * @return list<NodeInterface>
     */
    public function children(): array;
}
