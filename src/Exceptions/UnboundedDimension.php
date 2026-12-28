<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a metric declares a dimension that its format was told to refuse.
 */
final class UnboundedDimension extends InvalidArgumentException
{
    public function __construct(private readonly string $dimension)
    {
        $template = 'The dimension <%s> was declared unbounded. Emit it as a field of the same record instead.';

        parent::__construct(message: sprintf($template, $this->dimension));
    }
}
