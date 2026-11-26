<?php

declare(strict_types=1);

namespace RuleWire\Exporters;

use RuleWire\Ast\NodeInterface;

/**
 * Exports compiled AST structures to Graphviz DOT format.
 */
final class DotExporter
{
    public function export(NodeInterface $ast, string $graphName = 'RuleWireAST'): string
    {
        $safeName = preg_replace('/[^A-Za-z0-9_]/', '_', $graphName) ?: 'RuleWireAST';
        $lines = [
            sprintf('digraph %s {', $safeName),
            '    rankdir=TB;',
            '    node [shape=box, style="rounded,filled", fontname="monospace", fillcolor="#0f172a", fontcolor="#f8fafc", color="#38bdf8"];',
            '    edge [color="#64748b"];',
        ];

        $counter = 0;
        $this->visit($ast, $counter, $lines);
        $lines[] = '}';

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<string> $lines
     */
    private function visit(NodeInterface $node, int &$counter, array &$lines): string
    {
        $nodeId = 'n' . ($counter++);
        $label = addcslashes($node->label(), '"\\');
        $lines[] = sprintf('    %s [label="%s"];', $nodeId, $label);

        foreach ($node->children() as $child) {
            $childId = $this->visit($child, $counter, $lines);
            $lines[] = sprintf('    %s -> %s;', $nodeId, $childId);
        }

        return $nodeId;
    }
}
