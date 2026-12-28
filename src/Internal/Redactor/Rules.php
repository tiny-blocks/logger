<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class Rules
{
    private function __construct(private array $rules)
    {
    }

    public static function of(Rule ...$rules): Rules
    {
        return new Rules(rules: $rules);
    }

    public function merge(Rules $other): Rules
    {
        return new Rules(rules: [...$this->rules, ...$other->rules]);
    }

    public function under(FieldMatcher $scope): Rules
    {
        return new Rules(rules: array_map(
            static fn(Rule $rule): Rule => new ScopedRule(rule: $rule, scope: $scope),
            $this->rules
        ));
    }

    public function isEmpty(): bool
    {
        return $this->rules === [];
    }

    public function identity(): string
    {
        return implode(',', array_map(spl_object_id(...), $this->rules));
    }

    public function outcomesOf(FieldName $field): Outcomes
    {
        return Outcomes::from(outcomes: array_map(
            static fn(Rule $rule): Outcome => $rule->outcomeOf(field: $field),
            $this->rules
        ));
    }

    public function coversNumbers(): bool
    {
        return array_any($this->rules, static fn(Rule $rule): bool => $rule->coversNumbers());
    }
}
