<?php

declare(strict_types=1);

use RuleWire\Exceptions\EvaluationException;
use RuleWire\RuleWire;

enum SampleTier: string
{
    case Free = 'free';
    case Pro = 'pro';
}

final class SampleUserDto
{
    public function __construct(
        public string $name,
        public SampleTier $tier,
        private int $internalPin = 1234,
    ) {
    }

    public bool $isPro {
        get => $this->tier === SampleTier::Pro;
    }

    public function secretMethod(): string
    {
        return 'RCE';
    }
}

final class EvaluatorTest extends TestCase
{
    public function testArithmeticPrecedenceAndConcatenation(): void
    {
        $engine = RuleWire::create();
        $this->assertSame(14, $engine->evaluate('2 + 3 * 4'));
        $this->assertSame(20, $engine->evaluate('(2 + 3) * 4'));
        $this->assertSame(1, $engine->evaluate('10 % 3'));
        $this->assertSame('user:42', $engine->evaluate("'user:' ~ id", ['id' => 42]));
    }

    public function testBooleanOperatorsInContainsMatchesAndRegex(): void
    {
        $engine = RuleWire::create();
        $ctx = [
            'user' => ['role' => 'admin', 'email' => 'dev@hamidrezamoghaddam.ir', 'tags' => ['vip', 'beta']],
        ];

        $this->assertTrue($engine->matches("user.role in ['admin', 'moderator']", $ctx));
        $this->assertTrue($engine->matches("user.role not in ['guest', 'banned']", $ctx));
        $this->assertTrue($engine->matches("user.tags contains 'vip'", $ctx));
        $this->assertTrue($engine->matches("user.email ends_with '.ir'", $ctx));
        $this->assertTrue($engine->matches("user.email starts_with 'dev@'", $ctx));
        $this->assertTrue($engine->matches("user.email matches '/^dev@[a-z]+\\.ir$/'", $ctx));
    }

    public function testNestedDotAndBracketTraversalWithOptionalChaining(): void
    {
        $engine = RuleWire::create();
        $ctx = [
            'order' => [
                'items' => [
                    ['sku' => 'A1', 'price' => 250],
                ],
            ],
            'headers' => ['x-api-key' => 'secret'],
            'user' => null,
        ];

        $this->assertSame(250, $engine->evaluate('order.items[0].price', $ctx));
        $this->assertSame('secret', $engine->evaluate("headers['x-api-key']", $ctx));
        $this->assertSame(null, $engine->evaluate('user?.subscription?.plan', $ctx));
        $this->assertSame('free', $engine->evaluate("user?.subscription?.plan ?? 'free'", $ctx));
    }

    public function testObjectDtoEnumsAndPhp84PropertyHooks(): void
    {
        $engine = RuleWire::create();
        $dto = new SampleUserDto('Hamidreza', SampleTier::Pro);

        $this->assertTrue($engine->matches("actor.tier.value == 'pro' && actor.isPro == true", ['actor' => $dto]));
        // Private properties cannot be read!
        $this->assertSame(null, $engine->evaluate('actor.internalPin', ['actor' => $dto]));
    }

    public function testStrictUndefinedModeThrowsOnMissingKeys(): void
    {
        $strict = RuleWire::create(strictUndefined: true);
        $this->assertThrows(EvaluationException::class, static function () use ($strict): void {
            $strict->evaluate('missing_var == 1', []);
        });
        // Optional chaining still safely resolves missing nested properties on null
        $this->assertSame('fallback', $strict->evaluate("user?.plan ?? 'fallback'", ['user' => null]));
    }

    public function testShortCircuitSkipsRightHandSideEvaluation(): void
    {
        $engine = RuleWire::create();
        // Division by zero on right side MUST NOT execute due to short-circuiting!
        $resAnd = $engine->evaluateWithTrace('false && (10 / 0 == 1)');
        $this->assertFalse($resAnd->passed);
        $this->assertTrue($resAnd->trace !== null);
        $this->assertStringContains('[SKIPPED]', $resAnd->formatTrace());

        $resOr = $engine->evaluateWithTrace('true || (10 / 0 == 1)');
        $this->assertTrue($resOr->passed);
        $this->assertStringContains('[SKIPPED]', $resOr->formatTrace());
    }

    public function testTernaryConditionalsAndBuiltInFunctions(): void
    {
        $engine = RuleWire::create();
        $ctx = [
            'roles' => ['editor', 'reviewer'],
            'score' => 87.456,
            'name' => '  Hamidreza  ',
        ];

        $this->assertTrue($engine->matches("intersects(roles, ['admin', 'editor'])", $ctx));
        $this->assertTrue($engine->matches("subset(roles, ['admin', 'editor', 'reviewer'])", $ctx));
        $this->assertSame(87.46, $engine->evaluate('round(score, 2)', $ctx));
        $this->assertSame('hamidreza', $engine->evaluate('lower(trim(name))', $ctx));
        $this->assertSame('high', $engine->evaluate("in_range(score, 80, 100) ? 'high' : 'low'", $ctx));
    }

    public function testCustomFunctionRegistration(): void
    {
        $engine = RuleWire::create()->registerFunction(
            'is_work_email',
            static fn(string $email): bool => !str_ends_with($email, '@gmail.com'),
        );

        $this->assertTrue($engine->matches("is_work_email('ops@acme.io')"));
        $this->assertFalse($engine->matches("is_work_email('test@gmail.com')"));
    }
}
