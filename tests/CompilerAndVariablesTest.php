<?php

declare(strict_types=1);

use RuleWire\Exceptions\UnknownFunctionException;
use RuleWire\RuleWire;

final class CompilerAndVariablesTest extends TestCase
{
    public function testExtractsStaticVariablesCleanly(): void
    {
        $engine = RuleWire::create();
        $compiled = $engine->compile(
            "actor.id == resource.owner_id && request.headers['x-env'] == 'prod' && order?.items[0].price >= min_price"
        );

        $this->assertSame([
            'actor.id',
            'min_price',
            'order?.items[0].price',
            "request.headers['x-env']",
            'resource.owner_id',
        ], $compiled->variables);
    }

    public function testCompiledRuleReusesAstAcrossManyEvaluations(): void
    {
        $engine = RuleWire::create();
        $rule = $engine->compile("amount >= 100 && country in ['IR', 'DE']");

        $this->assertTrue($rule->matches(['amount' => 150, 'country' => 'IR']));
        $this->assertFalse($rule->matches(['amount' => 99, 'country' => 'IR']));
        $this->assertFalse($rule->matches(['amount' => 250, 'country' => 'FR']));
    }

    public function testStaticFunctionValidationCatchesUnknownFunctionBeforeRun(): void
    {
        $engine = RuleWire::create();
        $this->assertThrows(UnknownFunctionException::class, static function () use ($engine): void {
            $engine->validate('system("whoami") == "root"');
        });
    }
}
