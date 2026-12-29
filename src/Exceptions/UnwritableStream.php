<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a logger is built with something that is not an open and writable stream.
 */
final class UnwritableStream extends InvalidArgumentException
{
    public function __construct(private readonly string $received)
    {
        $template = 'A logger needs an open and writable stream, got <%s>.';

        parent::__construct(message: sprintf($template, $this->received));
    }
}
