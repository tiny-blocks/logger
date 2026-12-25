<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use Closure;

final readonly class KeepingRule implements Rule
{
    public function __construct(private FieldMatcher $fields, private Closure $maskingFunction)
    {
    }

    public function mentions(FieldName $field): bool
    {
        return $this->fields->matches(field: $field);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->mentions(field: $field)
            ? Outcome::kept(within: $this)
            : Outcome::hidden(
                within: $this,
                rendering: fn(bool|float|int|string $value): string => ($this->maskingFunction)((string)$value)
            );
    }

    public function coversNumbers(): bool
    {
        return $this->fields->coversNumbers();
    }
}
