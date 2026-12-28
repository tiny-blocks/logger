<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

final readonly class EscapedField
{
    private const string UNSAFE = '/[\p{Cc}\p{Cf}\p{Z}]/u';
    private const array SHORT_FORMS = ["\n" => '\\n', "\r" => '\\r', "\t" => '\\t'];
    private const string OUTSIDE_WORD = '/[^!-~]++/';
    private const string OUTSIDE_SENTENCE = '/[^ -~]++| (?=[^ =]++=)/';

    private function __construct(private string $value, private string $outside)
    {
    }

    public static function fromWord(string $value): EscapedField
    {
        return new EscapedField(value: $value, outside: self::OUTSIDE_WORD);
    }

    public static function fromSentence(string $value): EscapedField
    {
        return new EscapedField(value: $value, outside: self::OUTSIDE_SENTENCE);
    }

    public function toString(): string
    {
        $escaped = static fn(array $match): string => (
            self::SHORT_FORMS[$match[0]] ?? UnicodeEscape::from(character: $match[0])->toString()
        );

        return (string)preg_replace_callback(
            $this->outside,
            static fn(array $run): string => preg_replace_callback(
                self::UNSAFE,
                $escaped,
                mb_scrub($run[0], 'UTF-8')
            ),
            $this->value
        );
    }
}
