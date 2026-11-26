<?php

declare(strict_types=1);

namespace RuleWire;

/**
 * Immutable explainability node recording evaluation outcome for an AST subtree.
 */
final class TraceNode
{
    /** @param list<TraceNode> $children */
    public function __construct(
        public private(set) string $nodeId,
        public private(set) string $label,
        public private(set) mixed $value,
        public private(set) bool $shortCircuited = false,
        public private(set) array $children = [],
    ) {
    }

    public string $formattedValue {
        get {
            if ($this->shortCircuited) {
                return 'SKIPPED (short-circuited)';
            }
            return match (true) {
                is_bool($this->value) => $this->value ? 'true' : 'false',
                is_null($this->value) => 'null',
                is_string($this->value) => sprintf("'%s'", $this->value),
                is_array($this->value) => json_encode($this->value, JSON_UNESCAPED_UNICODE) ?: '[array]',
                is_object($this->value) => $this->value instanceof \BackedEnum
                    ? (string) $this->value->value
                    : $this->value::class,
                default => (string) $this->value,
            };
        }
    }

    /**
     * Render a compact ASCII tree breakdown for debugging & CLI inspection.
     */
    public function renderTree(int $indent = 0): string
    {
        $prefix = $indent === 0 ? '' : str_repeat('  ', $indent - 1) . '└─ ';
        $statusTag = $this->shortCircuited ? '[SKIPPED]' : ('=> ' . $this->formattedValue);
        $lines = [sprintf('%s%s %s', $prefix, $this->label, $statusTag)];

        foreach ($this->children as $child) {
            $lines[] = $child->renderTree($indent + 1);
        }

        return implode("\n", $lines);
    }

    /**
     * Flatten trace lookup map indexed by nodeId for visual exporters.
     *
     * @return array<string, TraceNode>
     */
    public function indexByNodeId(): array
    {
        $map = [$this->nodeId => $this];
        foreach ($this->children as $child) {
            $map += $child->indexByNodeId();
        }
        return $map;
    }
}
