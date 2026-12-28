<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class KeepingRule implements Rule
{
    public Outcome $named;
    private Outcome $others;

    public function __construct(Mask $mask, private FieldMatcher $fields)
    {
        $this->named = Outcome::kept(within: new EntriesRule(rule: $this));
        $this->others = Outcome::hidden(
            within: $this,
            rendering: static fn(bool|float|int|string $value): string => $mask->applyTo(hidden: (string)$value)
        );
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
