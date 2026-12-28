<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class SecretRule implements Rule
{
    private Outcome $named;
    private Outcome $others;

    public function __construct(Mask $mask, private FieldMatcher $fields)
    {
        $this->named = new ConcealingRule(mask: $mask)->outcome;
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
