<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use Closure;

final readonly class MaskingRule implements Rule
{
    private MaskedEntriesRule $entries;

    public function __construct(private FieldMatcher $fields, private Closure $maskingFunction)
    {
        $this->entries = new MaskedEntriesRule(rule: $this);
    }

    public function mentions(FieldName $field): bool
    {
        return $this->fields->matches(field: $field);
    }

    public function concealed(): Outcome
    {
        return Outcome::concealed(
            within: $this->entries,
            rendering: fn(bool|float|int|string $value): string => ($this->maskingFunction)((string)$value)
        );
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->mentions(field: $field) ? $this->concealed() : Outcome::kept(within: $this);
    }

    public function coversNumbers(): bool
    {
        return $this->fields->coversNumbers();
    }
}
