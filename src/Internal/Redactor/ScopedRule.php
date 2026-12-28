<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class ScopedRule implements Rule
{
    private Outcome $named;
    private Outcome $others;

    public function __construct(Rule $rule, private FieldMatcher $scope)
    {
        $this->named = Outcome::kept(within: $rule);
        $this->others = Outcome::kept(within: $this);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->scope->matches(field: $field) ? $this->named : $this->others;
    }

    public function coversNumbers(): bool
    {
        return $this->scope->coversNumbers();
    }
}
