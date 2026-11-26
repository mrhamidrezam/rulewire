<?php

declare(strict_types=1);

use RuleWire\Exceptions\ComplexityLimitException;
use RuleWire\Exceptions\EvaluationException;
use RuleWire\Exceptions\ParseException;
use RuleWire\Exceptions\UnknownFunctionException;
use RuleWire\RuleWire;

final class SecurityAndLimitsTest extends TestCase
{
    public function testForbidsDirectMethodCallsOnObjects(): void
    {
        $engine = RuleWire::create();
        $this->assertThrows(ParseException::class, static function () use ($engine): void {
            $engine->compile("actor.secretMethod() == 'RCE'");
        });
    }

    public function testBlocksArbitraryPhpFunctions(): void
    {
        $engine = RuleWire::create();
        foreach (['exec("ls")', 'shell_exec("id")', 'phpinfo()', 'eval("1+1")', 'file_get_contents("/etc/passwd")'] as $payload) {
            $this->assertThrows(UnknownFunctionException::class, static function () use ($engine, $payload): void {
                $engine->evaluate($payload);
            });
        }
    }

    public function testEnforcesMaxExpressionLength(): void
    {
        $engine = RuleWire::create(maxLength: 50);
        $this->assertThrows(ComplexityLimitException::class, static function () use ($engine): void {
            $engine->compile(str_repeat('a + ', 20) . 'b');
        });
    }

    public function testEnforcesMaxAstNestingDepth(): void
    {
        $engine = RuleWire::create(maxDepth: 10);
        $deep = str_repeat('(', 15) . '1 == 1' . str_repeat(')', 15);
        $this->assertThrows(ComplexityLimitException::class, static function () use ($engine, $deep): void {
            $engine->compile($deep);
        });
    }

    public function testEnforcesMaxNodeBudget(): void
    {
        $engine = RuleWire::create(maxNodes: 8);
        $this->assertThrows(ComplexityLimitException::class, static function () use ($engine): void {
            $engine->compile('1 + 2 + 3 + 4 + 5 + 6 + 7 + 8 + 9');
        });
    }

    public function testDivisionByZeroAndReDoSProtection(): void
    {
        $engine = RuleWire::create();
        $this->assertThrows(EvaluationException::class, static function () use ($engine): void {
            $engine->evaluate('10 / 0');
        });

        // Catastrophic backtracking pattern rejected safely
        $evilRegex = '/^(a+)+$/';
        $evilSubject = str_repeat('a', 30) . '!';
        $this->assertThrows(EvaluationException::class, static function () use ($engine, $evilRegex, $evilSubject): void {
            $engine->matches('s matches p', ['s' => $evilSubject, 'p' => $evilRegex]);
        });
    }
}
