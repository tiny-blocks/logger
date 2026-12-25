<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use TinyBlocks\Logger\Internal\Redactor\Coverages;
use TinyBlocks\Logger\Internal\Redactor\FieldMatcher;
use TinyBlocks\Logger\Internal\Redactor\FieldName;
use TinyBlocks\Logger\Internal\Redactor\FieldPlan;
use TinyBlocks\Logger\Internal\Redactor\NoCoverage;
use TinyBlocks\Logger\Internal\Redactor\RemovingRule;
use TinyBlocks\Logger\Internal\Redactor\RewritingRule;
use TinyBlocks\Logger\Internal\Redactor\RuledCoverage;
use TinyBlocks\Logger\Internal\Redactor\Rules;
use TinyBlocks\Logger\Internal\Redactor\TextPattern;

final class PlanCacheTest extends TestCase
{
    public function testPlanOfWhenNameIsLongThenItIsNotKept(): void
    {
        /** @Given a rule */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And a coverage built from it */
        $coverage = new Coverages()->of(rules: Rules::createFrom(elements: [$rule]));

        /** @And the plans kept so far */
        $plans = new ReflectionProperty(RuledCoverage::class, 'plans');

        /** @And the longest name that is kept */
        $coverage->planOf(key: str_repeat('k', 64));

        /** @When asking for a name one character longer */
        $coverage->planOf(key: str_repeat('k', 65));

        /** @Then only the first of them is kept */
        self::assertSame([str_repeat('k', 64)], array_keys((array)$plans->getValue($coverage)));
    }

    public function testPlannedWhenNameIsNewThenThePlanIsKept(): void
    {
        /** @Given a rule */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And a coverage built from it */
        $coverage = new Coverages()->of(rules: Rules::createFrom(elements: [$rule]));

        /** @When planning a name */
        $plan = $coverage->planned(field: FieldName::from(key: 'token'));

        /** @Then asking for that name returns the same plan */
        self::assertSame($plan, $coverage->planOf(key: 'token'));
    }

    public function testOfWhenRulesRepeatThenTheCoverageIsReused(): void
    {
        /** @Given the coverages of a logger */
        $coverages = new Coverages();

        /** @And its rules */
        $rules = Rules::createFrom(elements: [new RemovingRule(fields: new FieldMatcher(fields: ['token']))]);

        /** @When asking twice for what the same rules cover */
        $first = $coverages->of(rules: $rules);
        $second = $coverages->of(rules: $rules);

        /** @Then there is a single coverage */
        self::assertSame($first, $second);
    }

    public function testPlanOfWhenNameRepeatsThenThePlanIsReused(): void
    {
        /** @Given a rule */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And a coverage built from it */
        $coverage = new Coverages()->of(rules: Rules::createFrom(elements: [$rule]));

        /** @And a plan already kept for a name */
        $plans = new ReflectionProperty(RuledCoverage::class, 'plans');

        /** @And a plan nothing else could produce */
        $kept = FieldPlan::untouched(within: new NoCoverage());

        /** @And that plan in the place of the name */
        $plans->setValue($coverage, ['token' => $kept]);

        /** @When asking for the plan of the name */
        $plan = $coverage->planOf(key: 'token');

        /** @Then the kept one is returned without being built again */
        self::assertSame($kept, $plan);
    }

    public function testPlanOfWhenNamesAreManyThenOnlyTheLatestAreKept(): void
    {
        /** @Given a rule */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And a coverage built from it */
        $coverage = new Coverages()->of(rules: Rules::createFrom(elements: [$rule]));

        /** @And the plans kept so far */
        $plans = new ReflectionProperty(RuledCoverage::class, 'plans');

        /** @And as many names as the coverage keeps */
        array_map(static fn(int $number): FieldPlan => $coverage->planOf(key: sprintf('n%d', $number)), range(1, 512));

        /** @And all of them are kept */
        self::assertCount(512, (array)$plans->getValue($coverage));

        /** @When asking for one name more */
        $coverage->planOf(key: 'n513');

        /** @Then the room is given to the new one */
        self::assertSame(['n513'], array_keys((array)$plans->getValue($coverage)));
    }

    public function testPlanOfWhenNamesMeanTheSameThenTheyShareThePlan(): void
    {
        /** @Given a rule */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And a coverage built from it */
        $coverage = new Coverages()->of(rules: Rules::createFrom(elements: [$rule]));

        /** @When asking for the plans of two names the rule treats alike */
        $first = $coverage->planOf(key: 'plan');
        $second = $coverage->planOf(key: 'status');

        /** @Then a single plan serves both */
        self::assertSame($first, $second);
    }

    public function testOfWhenCoveragesAreManyThenTheEarlierAreForgotten(): void
    {
        /** @Given the coverages of a logger */
        $coverages = new Coverages();

        /** @And as many combinations of rules as they keep */
        $combinations = array_map(
            static fn(int $number): Rules => Rules::createFrom(
                elements: [new RemovingRule(fields: new FieldMatcher(fields: [$number]))]
            ),
            range(1, 256)
        );

        /** @And the first of them, with a plan of its own */
        $earliest = $coverages->of(rules: $combinations[0]);

        /** @And that plan */
        $earliest->planOf(key: 'plan');

        /** @And a rule none of them has */
        $rule = new RemovingRule(fields: new FieldMatcher(fields: ['token']));

        /** @And all the others */
        array_map(static fn(Rules $rules): RuledCoverage => $coverages->of(rules: $rules), $combinations);

        /** @And all of them are kept */
        self::assertCount(256, (array)new ReflectionProperty(Coverages::class, 'known')->getValue($coverages));

        /** @When asking for one combination more */
        $coverages->of(rules: Rules::createFrom(elements: [$rule]));

        /** @Then only the new one is kept */
        self::assertCount(1, (array)new ReflectionProperty(Coverages::class, 'known')->getValue($coverages));

        /** @And the earlier ones hold nothing, neither by name nor by meaning */
        self::assertSame([], new ReflectionProperty(RuledCoverage::class, 'plans')->getValue($earliest));
        self::assertSame([], new ReflectionProperty(RuledCoverage::class, 'plansByMention')->getValue($earliest));
    }

    public function testPlanOfWhenNoRuleNamesANumberThenPositionsShareAPlan(): void
    {
        /** @Given rules that name no number */
        $rules = Rules::createFrom(elements: [
            new RemovingRule(fields: new FieldMatcher(fields: ['token'])),
            new RewritingRule(pattern: TextPattern::from(pattern: '/a/', replacement: '#'))
        ]);

        /** @And a coverage built from them */
        $coverage = new Coverages()->of(rules: $rules);

        /** @And the plan of one position */
        $coverage->planOf(key: 7);

        /** @When asking for the plan of another */
        $coverage->planOf(key: 8);

        /** @Then a single plan is kept for every position */
        $plans = new ReflectionProperty(RuledCoverage::class, 'plans')->getValue($coverage);

        self::assertSame([0], array_keys((array)$plans));
    }

    public function testMentionOfWhenRuleRewritesEveryTextThenItNamesNoField(): void
    {
        /** @Given a rule that names a field and one that names none */
        $rules = Rules::createFrom(elements: [
            new RemovingRule(fields: new FieldMatcher(fields: ['token'])),
            new RewritingRule(pattern: TextPattern::from(pattern: '/a/', replacement: '#'))
        ]);

        /** @When asking which of them name the field */
        $mention = $rules->mentionOf(field: FieldName::from(key: 'token'));

        /** @Then only the first does, on a field that is not a position */
        self::assertSame(',1,', $mention);
    }
}
