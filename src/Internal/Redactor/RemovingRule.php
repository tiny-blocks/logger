<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class RemovingRule implements Rule
{
    public function __construct(private FieldMatcher $fields)
    {
    }

    public function mentions(FieldName $field): bool
    {
        return $this->fields->matches(field: $field);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->mentions(field: $field) ? Outcome::removed(within: $this) : Outcome::kept(within: $this);
    }

    public function coversNumbers(): bool
    {
        return $this->fields->coversNumbers();
    }
}
