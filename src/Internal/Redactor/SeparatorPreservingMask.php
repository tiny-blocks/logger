<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class SeparatorPreservingMask implements MaskStyle
{
    private const string READABLE = '/[\p{L}\p{M}\p{N}]/u';
    private const string READABLE_BYTES = '/[a-zA-Z\d\x80-\xFF]/';

    public function applyTo(string $hidden): string
    {
        return (
            preg_replace(self::READABLE, MaskStyle::CHARACTER, $hidden)
            ?? preg_replace(self::READABLE_BYTES, MaskStyle::CHARACTER, $hidden)
        );
    }
}
