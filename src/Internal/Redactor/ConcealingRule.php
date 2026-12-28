<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class ConcealingRule implements Rule
{
    public Outcome $outcome;

    public function __construct(Mask $mask)
    {
        $this->outcome = Outcome::concealed(
            within: $this,
            rendering: static fn(bool|float|int|string $value): string => $mask->applyTo(hidden: (string)$value)
        );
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
