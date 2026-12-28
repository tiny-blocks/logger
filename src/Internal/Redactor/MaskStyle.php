<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

/**
 * How the hidden part of a value is rendered.
 */
interface MaskStyle
{
    public const string CHARACTER = '*';

    /**
     * Renders the mask covering the hidden part of a value.
     *
     * @param string $hidden The part of the value that must not be shown.
     * @return string The mask that takes its place.
     */
    public function applyTo(string $hidden): string;
}
