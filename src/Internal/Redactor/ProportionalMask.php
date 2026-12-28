<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class ProportionalMask implements MaskStyle
{
    public function applyTo(string $hidden): string
    {
        return str_repeat(MaskStyle::CHARACTER, mb_strlen($hidden, 'UTF-8'));
    }
}
