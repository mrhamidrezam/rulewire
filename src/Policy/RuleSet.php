<?php

declare(strict_types=1);

namespace RuleWire\Policy;

use RuleWire\Exceptions\ParseException;
use RuleWire\RuleWire;

/**
 * Priority-ordered Policy Engine & RuleSet evaluator with JSON manifest loading.
 */
final class RuleSet
{
    /** @var list<PolicyRule> */
    private array $rules = [];

    public function __construct(
        private readonly RuleWire $engine,
        private readonly RuleStrategy $strategy = RuleStrategy::FirstMatch,
    ) {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function add(
        string $id,
        string $expression,
        int $priority = 0,
        string $effect = 'allow',
        string $description = '',
        array $metadata = [],
    ): self {
        $compiled = $this->engine->compile($expression);
        $compiled->validateFunctions();

        $this->rules[] = new PolicyRule(
            id: $id,
            compiled: $compiled,
            priority: $priority,
            effect: $effect,
            description: $description,
            metadata: $metadata,
        );

        // Sort descending by priority while preserving insertion order for equal priorities
        usort(
            $this->rules,
            static fn(PolicyRule $a, PolicyRule $b): int => $b->priority <=> $a->priority,
        );

        return $this;
    }

    /**
     * Load a declarative policy RuleSet from a JSON string.
     */
    public static function fromJson(string $json, ?RuleWire $engine = null): self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new ParseException('Invalid JSON payload provided for RuleSet.');
        }

        $strategyRaw = isset($data['strategy']) && is_string($data['strategy']) ? $data['strategy'] : 'first';
        $strategy = RuleStrategy::tryFrom($strategyRaw)
            ?? throw new ParseException(sprintf("Invalid RuleSet strategy '%s'.", $strategyRaw));

        $set = new self($engine ?? RuleWire::create(), $strategy);

        $rules = $data['rules'] ?? [];
        if (!is_array($rules)) {
            throw new ParseException("JSON field 'rules' must be an array.");
        }

        foreach ($rules as $idx => $entry) {
            if (!is_array($entry) || empty($entry['id']) || empty($entry['expression'])) {
                throw new ParseException(sprintf('Rule entry at index %d requires non-empty id and expression.', $idx));
            }
            $set->add(
                id: (string) $entry['id'],
                expression: (string) $entry['expression'],
                priority: (int) ($entry['priority'] ?? 0),
                effect: (string) ($entry['effect'] ?? 'allow'),
                description: (string) ($entry['description'] ?? ''),
                metadata: is_array($entry['metadata'] ?? null) ? $entry['metadata'] : [],
            );
        }

        return $set;
    }

    /**
     * @return list<PolicyRule>
     */
    public function getRules(): array
    {
        return $this->rules;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function evaluate(array $context = [], bool $withTrace = false): PolicyDecision
    {
        $start = hrtime(true);
        $matchedRules = [];
        $results = [];

        foreach ($this->rules as $rule) {
            $evalResult = $withTrace
                ? $rule->compiled->evaluateWithTrace($context)
                : $this->engine->evaluateResult($rule->compiled, $context);

            $results[$rule->id] = $evalResult;
            $passed = $evalResult->passed;

            if ($passed) {
                $matchedRules[] = $rule;

                if ($this->strategy === RuleStrategy::AnyMatch || $this->strategy === RuleStrategy::FirstMatch) {
                    return new PolicyDecision(
                        matched: true,
                        strategy: $this->strategy,
                        winningRule: $rule,
                        matchedRules: $matchedRules,
                        results: $results,
                        durationMicros: round((hrtime(true) - $start) / 1000.0, 3),
                    );
                }
            } elseif ($this->strategy === RuleStrategy::AllMatch) {
                return new PolicyDecision(
                    matched: false,
                    strategy: $this->strategy,
                    winningRule: $rule,
                    matchedRules: $matchedRules,
                    results: $results,
                    durationMicros: round((hrtime(true) - $start) / 1000.0, 3),
                );
            }
        }

        $matched = match ($this->strategy) {
            RuleStrategy::AllMatch => $this->rules !== [],
            RuleStrategy::AnyMatch, RuleStrategy::FirstMatch => false,
            RuleStrategy::CollectAll => $matchedRules !== [],
        };

        $winning = match ($this->strategy) {
            RuleStrategy::AllMatch => $matched ? ($this->rules[0] ?? null) : null,
            RuleStrategy::CollectAll => $matchedRules[0] ?? null,
            default => null,
        };

        return new PolicyDecision(
            matched: $matched,
            strategy: $this->strategy,
            winningRule: $winning,
            matchedRules: $matchedRules,
            results: $results,
            durationMicros: round((hrtime(true) - $start) / 1000.0, 3),
        );
    }
}
