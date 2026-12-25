<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

final readonly class EscapedField
{
    private const string UNSAFE = '/[\p{Cc}\p{Z}]/u';
    private const string NOT_PLAIN = '/[^!-~]++/';
    private const array SHORT_FORMS = ["\n" => '\\n', "\r" => '\\r', "\t" => '\\t'];

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): EscapedField
    {
        return new EscapedField(value: $value);
    }

    public function toString(): string
    {
        $template = '\\u%04x';
        $escaped = static fn(array $match): string => (
            self::SHORT_FORMS[$match[0]] ?? sprintf($template, mb_ord($match[0], 'UTF-8'))
        );

        return (string)preg_replace_callback(
            self::NOT_PLAIN,
            static fn(array $run): string => preg_replace_callback(
                self::UNSAFE,
                $escaped,
                mb_scrub($run[0], 'UTF-8')
            ),
            $this->value
        );
    }
}
