<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use RuleWire\Policy\RuleSet;
use RuleWire\RuleWire;

$engine = RuleWire::create();
$json = file_get_contents(__DIR__ . '/policy.json');
assert($json !== false);

$policy = RuleSet::fromJson($json, $engine);

$decision = $policy->evaluate([
    'actor' => ['id' => 42, 'role' => 'editor', 'roles' => ['editor'], 'suspended' => false],
    'resource' => ['owner_id' => 42, 'locked' => false],
]);

echo "Allowed: " . ($decision->allowed ? 'YES' : 'NO') . "\n";
echo "Winning Rule: " . ($decision->winningRule?->id ?? 'none') . "\n";
echo "Tier Metadata: " . $decision->getMetadata('tier', 'standard') . "\n";
