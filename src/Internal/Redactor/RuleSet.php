<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class RuleSet implements Redaction
{
    public Coverage $coverage;

    private function __construct(private Rules $rules)
    {
        $this->coverage = $rules->isEmpty() ? new NoCoverage() : new Coverages()->of(rules: $rules);
    }

    public static function empty(): RuleSet
    {
        return new RuleSet(rules: Rules::createFromEmpty());
    }

    public static function single(Rule $rule): RuleSet
    {
        return new RuleSet(rules: Rules::createFrom(elements: [$rule]));
    }

    public function merge(RuleSet $other): RuleSet
    {
        return new RuleSet(rules: $this->rules->merge(other: $other->rules));
    }

    public function under(FieldMatcher $scope): RuleSet
    {
        return new RuleSet(
            rules: $this->rules->map(
                transformations: static fn(Rule $rule): Rule => new ScopedRule(rule: $rule, scope: $scope)
            )
        );
    }

    public function redact(array $payload): array
    {
        return PayloadWalk::keeping()->from(payload: $payload, coverage: $this->coverage);
    }
}
