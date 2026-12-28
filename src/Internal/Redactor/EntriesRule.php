<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class EntriesRule implements Rule
{
    public function __construct(private MaskingRule|KeepingRule $rule)
    {
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $field->isPosition() ? $this->rule->named : $this->rule->outcomeOf(field: $field);
    }

    public function coversNumbers(): bool
    {
        return $this->rule->coversNumbers();
    }
}
