<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class ScopedRule implements Rule
{
    public function __construct(private Rule $rule, private FieldMatcher $scope)
    {
    }

    public function mentions(FieldName $field): bool
    {
        return $this->scope->matches(field: $field);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return Outcome::kept(within: $this->mentions(field: $field) ? $this->rule : $this);
    }

    public function coversNumbers(): bool
    {
        return $this->scope->coversNumbers();
    }
}
