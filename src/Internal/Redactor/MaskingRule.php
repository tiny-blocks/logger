<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\Visibility;

final readonly class MaskingRule implements Rule
{
    public Outcome $named;
    private Outcome $others;

    public function __construct(Mask $mask, private FieldMatcher $fields, Visibility $visibility)
    {
        $this->named = Outcome::concealed(
            within: new EntriesRule(rule: $this),
            rendering: static fn(bool|float|int|string $value): string => $visibility->applyTo(
                mask: $mask,
                value: (string)$value
            )
        );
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
