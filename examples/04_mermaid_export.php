<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use RuleWire\RuleWire;

$engine = RuleWire::create();
$compiled = $engine->compile("env == 'prod' && (error_rate > 0.05 || latency_p99 >= 300)");
$result = $compiled->evaluateWithTrace([
    'env' => 'staging',
    'error_rate' => 0.12,
    'latency_p99' => 410,
]);

echo "=== Mermaid Decision Tree (with live execution statuses) ===\n";
echo $compiled->toMermaid($result) . "\n";
