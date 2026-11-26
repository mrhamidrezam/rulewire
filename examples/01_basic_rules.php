<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use RuleWire\RuleWire;

$engine = RuleWire::create();

$expr = "user.tier in ['pro', 'enterprise'] && order.total >= 500_000 && !order.refunded";

$eligible = $engine->matches($expr, [
    'user' => ['tier' => 'pro'],
    'order' => ['total' => 750_000, 'refunded' => false],
]);

echo "Eligible for VIP shipping: " . ($eligible ? 'YES' : 'NO') . "\n";

$discountRate = $engine->evaluate(
    "order.total >= 1_000_000 ? 0.20 : (user.tier == 'pro' ? 0.10 : 0.0)",
    [
        'user' => ['tier' => 'pro'],
        'order' => ['total' => 750_000],
    ]
);

echo "Computed discount rate: {$discountRate}\n";
