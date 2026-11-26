<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use RuleWire\RuleWire;

$engine = RuleWire::create();

$compiled = $engine->validate(
    "actor.active == true && (actor.role == 'admin' || (actor.score >= 80 && request.country in ['DE', 'FR', 'IR']))"
);

echo "Referenced variables: " . implode(', ', $compiled->variables) . "\n\n";

$result = $compiled->evaluateWithTrace([
    'actor' => ['active' => true, 'role' => 'member', 'score' => 62],
    'request' => ['country' => 'DE'],
]);

echo "Outcome: " . ($result->passed ? 'ALLOWED' : 'DENIED') . " ({$result->durationMicros} µs)\n";
echo "Explainability Trace:\n" . $result->formatTrace() . "\n";
