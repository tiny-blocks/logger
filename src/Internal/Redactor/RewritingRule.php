<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class RewritingRule implements Rule
{
    public function __construct(private TextPattern $pattern)
    {
    }

    public function mentions(FieldName $field): bool
    {
        return false;
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return Outcome::hidden(
            within: $this,
            rendering: fn(bool|float|int|string $value): bool|float|int|string => is_string($value)
                ? $this->pattern->rewrite(text: $value)
                : $value
        );
    }

    public function coversNumbers(): bool
    {
        return false;
    }
}
