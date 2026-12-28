<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class ShellPattern
{
    private const string TOKENS = '/(?<any>\*+)|(?<one>\?)'
        . '|\[(?<negation>[!^]?)(?<members>(?:\[:\w+:]|[^]]|](?!\z))(?:\[:\w+:]|[^]])*)]'
        . '|\\\\(?<escaped>.)|(?<literal>[^*?[\\\\]+|.)/s';
    private const string BOUNDARY = "\0";
    private const string SEPARATORS = '/\A-|-\z|[. ]/';
    private const string UNMATCHABLE = '(?!)';

    private function __construct(private string $translated)
    {
    }

    public static function from(string $pattern): ShellPattern
    {
        $character = '%s%s';

        return new ShellPattern(translated: preg_replace_callback(
            self::TOKENS,
            static fn(array $token): string => match (true) {
                isset($token['any'])     => self::BOUNDARY,
                isset($token['one'])     => '.',
                isset($token['members']) => sprintf(
                    '[%s%s]',
                    $token['negation'] === '' ? '' : '^',
                    addcslashes(preg_replace(self::SEPARATORS, '_', strtolower($token['members'])), '\\^~')
                ),
                default                  => preg_quote(
                    FieldName::from(key: sprintf($character, $token['escaped'], $token['literal']))->value,
                    '~'
                )
            },
            $pattern,
            flags: PREG_UNMATCHED_AS_NULL
        ));
    }

    public function segments(): array
    {
        $template = '~%s~su';

        return @preg_match(sprintf($template, $this->translated), '') === false
            ? [self::UNMATCHABLE]
            : explode(self::BOUNDARY, $this->translated);
    }
}
