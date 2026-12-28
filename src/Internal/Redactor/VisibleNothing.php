<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class VisibleNothing implements VisibleShape
{
    public function applyTo(Mask $mask, string $value): string
    {
        return $mask->applyTo(hidden: $value);
    }
}
