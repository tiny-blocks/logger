<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Exceptions\NegativeMaskLength;

final readonly class FixedMask implements MaskStyle
{
    private string $mask;

    public function __construct(int $length)
    {
        if ($length < 0) {
            $template = 'Mask length cannot be negative, got %d.';

            throw new NegativeMaskLength(message: sprintf($template, $length));
        }

        $this->mask = str_repeat(MaskStyle::CHARACTER, $length);
    }

    public function applyTo(string $hidden): string
    {
        return $this->mask;
    }
}
