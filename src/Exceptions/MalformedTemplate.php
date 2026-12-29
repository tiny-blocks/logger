<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;
use Throwable;

/**
 * Raised when a logger is built with a line template that can never be rendered.
 */
final class MalformedTemplate extends InvalidArgumentException
{
    public function __construct(private readonly string $format, Throwable $previous)
    {
        $template = 'The template <%s> is not a format for up to six texts.';

        parent::__construct(message: sprintf($template, $this->format), previous: $previous);
    }
}
