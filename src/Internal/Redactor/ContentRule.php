<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Redaction;

final readonly class ContentRule implements Rule
{
    private Outcome $named;
    private Outcome $others;

    public function __construct(private FieldMatcher $scope, ScopedRedaction $content, Redaction $redaction)
    {
        $this->others = Outcome::opened(within: $this, content: $content);
        $this->named = $redaction instanceof ScopedRedaction
            ? Outcome::opened(within: $redaction->rule(), content: $content)
            : $this->others;
    }

    public function outcomeOf(FieldName $field): Outcome
    {
        return $this->scope->matches(field: $field) ? $this->named : $this->others;
    }

    public function coversNumbers(): bool
    {
        return $this->scope->coversNumbers();
    }
}
