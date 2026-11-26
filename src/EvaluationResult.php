<?php

declare(strict_types=1);

namespace RuleWire;

/**
 * Evaluation output with PHP 8.4 property hook and asymmetric visibility.
 */
final class EvaluationResult
{
    public bool $passed {
        get => (bool) $this->value;
    }

    public function __construct(
        public private(set) string $expression,
        public private(set) mixed $value,
        public private(set) float $durationMicros,
        public private(set) ?TraceNode $trace = null,
    ) {
    }

    public function formatTrace(): string
    {
        if ($this->trace === null) {
            return sprintf('%s => %s (trace disabled)', $this->expression, $this->passed ? 'true' : 'false');
        }

        return $this->trace->renderTree();
    }
}
