<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class MaskedEntriesRule implements Rule
{
    public function __construct(private MaskingRule $rule)
    {
    }

    public function mentions(FieldName $field): bool
    {
        return $this->rule->mentions(field: $field);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $field->isPosition() ? $this->rule->concealed() : $this->rule->outcomeOf(field: $field);
    }

    public function coversNumbers(): bool
    {
        return $this->rule->coversNumbers();
    }
}
