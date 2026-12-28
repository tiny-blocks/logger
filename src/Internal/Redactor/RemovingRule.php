<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class RemovingRule implements Rule
{
    private Outcome $named;
    private Outcome $others;

    public function __construct(private FieldMatcher $fields)
    {
        $this->named = Outcome::removed(within: $this);
        $this->others = Outcome::kept(within: $this);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->fields->matches(field: $field) ? $this->named : $this->others;
    }

    public function coversNumbers(): bool
    {
        return $this->fields->coversNumbers();
    }
}
