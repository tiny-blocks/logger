<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Exceptions\MalformedRedactionPattern;

final readonly class TextPattern
{
    private const string UNREADABLE = '[unreadable text]';

    private function __construct(private string $pattern, private string $replacement)
    {
        if (@preg_match($pattern, '') === false) {
            $template = 'Pattern is not a valid regular expression: %s.';

            throw new MalformedRedactionPattern(message: sprintf($template, $pattern));
        }
    }

    public static function from(string $pattern, string $replacement): TextPattern
    {
        return new TextPattern(pattern: $pattern, replacement: $replacement);
    }

    public function rewrite(string $text): string
    {
        return (
            preg_replace($this->pattern, $this->replacement, $text)
            ?? preg_replace($this->pattern, $this->replacement, mb_scrub($text, 'UTF-8'))
            ?? self::UNREADABLE
        );
    }
}
