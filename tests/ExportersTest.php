<?php

declare(strict_types=1);

use RuleWire\RuleWire;

final class ExportersTest extends TestCase
{
    public function testExportsStaticMermaidAndDotDiagrams(): void
    {
        $engine = RuleWire::create();
        $compiled = $engine->compile("plan == 'pro' && seats > 5");

        $mermaid = $compiled->toMermaid();
        $this->assertStringContains('flowchart TD', $mermaid);
        $this->assertStringContains('n0["&&"]:::opNode', $mermaid);
        $this->assertStringContains('n0 --> n1', $mermaid);

        $dot = $compiled->toDot('BillingRule');
        $this->assertStringContains('digraph BillingRule {', $dot);
        $this->assertStringContains('n0 -> n1;', $dot);
    }

    public function testExportsLiveTraceAnnotatedMermaidWithShortCircuitStyling(): void
    {
        $engine = RuleWire::create();
        $compiled = $engine->compile("env == 'prod' && latency > 200");
        $result = $compiled->evaluateWithTrace(['env' => 'dev', 'latency' => 500]);

        $mermaid = $compiled->toMermaid($result);
        $this->assertStringContains(':::failed', $mermaid);
        $this->assertStringContains('SKIPPED (short-circuited)', $mermaid);
        $this->assertStringContains(':::skipped', $mermaid);
    }
}
