<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

/**
 * Which part of a value stays readable.
 */
interface VisibleShape
{
    /**
     * Masks the part of the value that the shape hides.
     *
     * @param Mask $mask The strategy rendering the hidden part.
     * @param string $value The original value.
     * @return string The value with its hidden part masked.
     */
    public function applyTo(Mask $mask, string $value): string;
}
