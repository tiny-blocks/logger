<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

final class DuplicateMetricIdentifier extends InvalidArgumentException
{
    public function __construct(private readonly string $identifier)
    {
        parent::__construct(
            message: sprintf(
                'The name <%s> is carried by two of these at once: the metric, a field, and a dimension. All of '
                . 'them land at the root of the same record, so one would silently replace the other.',
                $this->identifier
            )
        );
    }
}
