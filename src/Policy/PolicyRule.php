<?php

declare(strict_types=1);

namespace RuleWire\Policy;

use RuleWire\CompiledRule;

/**
 * Immutable named rule entry inside a Policy RuleSet.
 */
final readonly class PolicyRule
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public string $id,
        public CompiledRule $compiled,
        public int $priority = 0,
        public string $effect = 'allow',
        public string $description = '',
        public array $metadata = [],
    ) {
    }
}
