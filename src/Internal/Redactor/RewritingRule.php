<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class RewritingRule implements Rule
{
    private Outcome $outcome;

    public function __construct(TextPattern $pattern)
    {
        $this->outcome = Outcome::hidden(within: $this, rendering: $pattern);
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->outcome;
    }

    public function coversNumbers(): bool
    {
        return false;
    }
}
