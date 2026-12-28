<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a fixed mask is configured with a negative number of characters.
 */
final class NegativeMaskLength extends InvalidArgumentException
{
}
