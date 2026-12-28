<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

final readonly class UnicodeEscape
{
    private function __construct(private string $character)
    {
    }

    public static function from(string $character): UnicodeEscape
    {
        return new UnicodeEscape(character: $character);
    }

    public function toString(): string
    {
        $template = '\\u%04x';

        return strlen($this->character) === 1
            ? sprintf($template, ord($this->character))
            : trim(json_encode($this->character, JSON_THROW_ON_ERROR), '"');
    }
}
