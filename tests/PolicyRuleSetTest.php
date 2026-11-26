<?php

declare(strict_types=1);

use RuleWire\Policy\RuleSet;
use RuleWire\Policy\RuleStrategy;
use RuleWire\RuleWire;

final class PolicyRuleSetTest extends TestCase
{
    public function testFirstMatchRespectsPriorityAndExplicitDeny(): void
    {
        $json = file_get_contents(__DIR__ . '/../examples/policy.json');
        $this->assertTrue($json !== false);

        $set = RuleSet::fromJson((string) $json);

        // Suspended admin must still be denied because deny-suspended has priority 100
        $suspendedAdmin = $set->evaluate([
            'actor' => ['id' => 1, 'role' => 'admin', 'suspended' => true],
            'resource' => ['owner_id' => 1, 'locked' => false],
        ]);
        $this->assertTrue($suspendedAdmin->matched);
        $this->assertFalse($suspendedAdmin->allowed);
        $this->assertSame('deny-suspended-accounts', $suspendedAdmin->winningRule?->id);

        // Active owner editing unlocked resource succeeds
        $ownerEdit = $set->evaluate([
            'actor' => ['id' => 7, 'role' => 'member', 'suspended' => false],
            'resource' => ['owner_id' => 7, 'locked' => false],
        ]);
        $this->assertTrue($ownerEdit->allowed);
        $this->assertSame('allow-owner-when-unlocked', $ownerEdit->winningRule?->id);
        $this->assertSame('owner', $ownerEdit->getMetadata('tier'));
    }

    public function testAllMatchStrategyFailsFast(): void
    {
        $engine = RuleWire::create();
        $set = $engine->createRuleSet(RuleStrategy::AllMatch)
            ->add('has-kyc', 'user.kyc_verified == true', priority: 20)
            ->add('min-balance', 'wallet.balance >= 100', priority: 10);

        $fail = $set->evaluate(['user' => ['kyc_verified' => false], 'wallet' => ['balance' => 500]]);
        $this->assertFalse($fail->allowed);
        $this->assertSame('has-kyc', $fail->winningRule?->id);
        $this->assertSame(1, count($fail->results)); // Short-circuited second rule!

        $pass = $set->evaluate(['user' => ['kyc_verified' => true], 'wallet' => ['balance' => 500]]);
        $this->assertTrue($pass->allowed);
    }

    public function testCollectAllStrategyWithDenyOverride(): void
    {
        $engine = RuleWire::create();
        $set = $engine->createRuleSet(RuleStrategy::CollectAll)
            ->add('vip-allow', "tier == 'vip'", effect: 'allow')
            ->add('sanctioned-deny', "country == 'XX'", effect: 'deny');

        $decision = $set->evaluate(['tier' => 'vip', 'country' => 'XX']);
        $this->assertSame(2, count($decision->matchedRules));
        $this->assertFalse($decision->allowed); // explicit deny beats allow
    }
}
