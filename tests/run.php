<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/TestCase.php';

$testFiles = [
    __DIR__ . '/LexerAndParserTest.php',
    __DIR__ . '/EvaluatorTest.php',
    __DIR__ . '/CompilerAndVariablesTest.php',
    __DIR__ . '/SecurityAndLimitsTest.php',
    __DIR__ . '/PolicyRuleSetTest.php',
    __DIR__ . '/ExportersTest.php',
    __DIR__ . '/CliTest.php',
];

foreach ($testFiles as $file) {
    require_once $file;
}

$classes = [
    LexerAndParserTest::class,
    EvaluatorTest::class,
    CompilerAndVariablesTest::class,
    SecurityAndLimitsTest::class,
    PolicyRuleSetTest::class,
    ExportersTest::class,
    CliTest::class,
];

echo "\n=== RuleWire Test Suite (PHP " . PHP_VERSION . ") ===\n";

$startTime = hrtime(true);
$passed = 0;
$failed = 0;
$totalAssertions = 0;

foreach ($classes as $class) {
    echo "\n{$class}\n";
    $ref = new ReflectionClass($class);
    foreach ($ref->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (!str_starts_with($method->getName(), 'test')) {
            continue;
        }
        /** @var TestCase $instance */
        $instance = $ref->newInstance();
        try {
            $method->invoke($instance);
            echo "  ✔ {$method->getName()}\n";
            $passed++;
            $totalAssertions += $instance->getAssertionsCount();
        } catch (Throwable $e) {
            echo "  ✖ {$method->getName()} -> {$e->getMessage()}\n";
            $failed++;
        }
    }
}

$elapsedSec = (hrtime(true) - $startTime) / 1e9;
echo "\n" . str_repeat('─', 50) . "\n";
echo sprintf(
    "%s (%d tests, %d assertions, %.3f s)\n\n",
    $failed === 0 ? 'OK' : 'FAILURES',
    $passed + $failed,
    $totalAssertions,
    $elapsedSec,
);

exit($failed === 0 ? 0 : 1);
