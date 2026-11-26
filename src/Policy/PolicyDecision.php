<?php

declare(strict_types=1);

namespace RuleWire\Policy;

use RuleWire\EvaluationResult;

/**
 * Aggregate policy verdict produced by evaluating a RuleSet.
 * Explicit 'deny' rules take precedence over 'allow' rules across all strategies.
 */
final class PolicyDecision
{
    public bool $allowed {
        get => $this->matched
            && $this->winningRule?->effect !== 'deny'
            && !array_any($this->matchedRules, static fn(PolicyRule $r): bool => $r->effect === 'deny');
    }

    /**
     * @param list<PolicyRule> $matchedRules
     * @param array<string, EvaluationResult> $results
     */
    public function __construct(
        public private(set) bool $matched,
        public private(set) RuleStrategy $strategy,
        public private(set) ?PolicyRule $winningRule,
        public private(set) array $matchedRules,
        public private(set) array $results,
        public private(set) float $durationMicros,
    ) {
    }

    public function getMetadata(string $key, mixed $default = null): mixed
    {
        return $this->winningRule?->metadata[$key] ?? $default;
    }
}
