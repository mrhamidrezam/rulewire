<?php

declare(strict_types=1);

namespace RuleWire\Exporters;

use RuleWire\Ast\NodeInterface;
use RuleWire\TraceNode;

/**
 * Exports compiled AST structures (optionally annotated with runtime evaluation outcomes) to Mermaid flowcharts.
 */
final class MermaidExporter
{
    public function export(NodeInterface $ast, ?TraceNode $trace = null): string
    {
        $lines = ['flowchart TD'];

        if ($trace !== null) {
            $lines[] = '    classDef passed fill:#064e3b,stroke:#10b981,stroke-width:2px,color:#ecfdf5;';
            $lines[] = '    classDef failed fill:#7f1d1d,stroke:#ef4444,stroke-width:2px,color:#fef2f2;';
            $lines[] = '    classDef valueNode fill:#1e3a5f,stroke:#38bdf8,stroke-width:2px,color:#f0f9ff;';
            $lines[] = '    classDef skipped fill:#1e293b,stroke:#64748b,stroke-dasharray: 5 5,color:#94a3b8;';
        } else {
            $lines[] = '    classDef opNode fill:#1e293b,stroke:#38bdf8,stroke-width:2px,color:#f8fafc;';
            $lines[] = '    classDef leafNode fill:#0f172a,stroke:#64748b,stroke-width:1px,color:#cbd5e1;';
        }

        $traceMap = $trace?->indexByNodeId() ?? [];
        $counter = 0;

        $this->visit($ast, $counter, $lines, $traceMap);

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<string> $lines
     * @param array<string, TraceNode> $traceMap
     */
    private function visit(NodeInterface $node, int &$counter, array &$lines, array $traceMap): string
    {
        $nodeId = 'n' . ($counter++);
        $label = $this->escapeLabel($node->label());
        $children = $node->children();

        if (isset($traceMap[$nodeId])) {
            $traceNode = $traceMap[$nodeId];
            $valText = $this->escapeLabel($traceNode->formattedValue);
            $nodeText = sprintf('%s["%s<br/>%s"]', $nodeId, $label, $valText);

            $styleClass = match (true) {
                $traceNode->shortCircuited => 'skipped',
                is_bool($traceNode->value) => $traceNode->value ? 'passed' : 'failed',
                default => 'valueNode',
            };
            $lines[] = sprintf('    %s:::%s', $nodeText, $styleClass);
        } else {
            $styleClass = $children === [] ? 'leafNode' : 'opNode';
            $lines[] = sprintf('    %s["%s"]:::%s', $nodeId, $label, $styleClass);
        }

        foreach ($children as $child) {
            $childId = $this->visit($child, $counter, $lines, $traceMap);
            $lines[] = sprintf('    %s --> %s', $nodeId, $childId);
        }

        return $nodeId;
    }

    private function escapeLabel(string $text): string
    {
        return str_replace(['"', '<', '>'], ["'", '&lt;', '&gt;'], $text);
    }
}
