<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the name or the namespace of a metric, or the name of a field or a dimension, is blank.
 */
final class BlankMetricIdentifier extends InvalidArgumentException
{
    public function __construct(private readonly string $identifier)
    {
        $template = 'The metric %s cannot be blank.';

        parent::__construct(message: sprintf($template, $this->identifier));
    }
}
