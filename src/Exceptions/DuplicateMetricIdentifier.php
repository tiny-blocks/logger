<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when two of a metric, its fields, and its dimensions have the same name.
 */
final class DuplicateMetricIdentifier extends InvalidArgumentException
{
    public function __construct(private readonly string $identifier)
    {
        $template = 'The name <%s> is carried by two of these at once: the metric, a field, and a dimension.';

        parent::__construct(message: sprintf($template, $this->identifier));
    }
}
