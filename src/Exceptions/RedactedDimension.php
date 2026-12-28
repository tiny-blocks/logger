<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a redaction covers the value of a metric dimension.
 */
final class RedactedDimension extends InvalidArgumentException
{
    public function __construct(private readonly string $dimension)
    {
        $template = 'The dimension <%s> is covered by a redaction. Emit it as a field instead.';

        parent::__construct(message: sprintf($template, $this->dimension));
    }
}
