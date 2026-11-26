<?php

declare(strict_types=1);

namespace RuleWire\Parser;

use RuleWire\Ast\NodeInterface;

/**
 * Immutable parser output carrying the AST root and structural complexity metrics.
 */
final readonly class ParseResult
{
    public function __construct(
        public NodeInterface $ast,
        public int $nodeCount,
        public int $maxDepth,
    ) {
    }
}
