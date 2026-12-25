<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class Glob
{
    private const string TOKENS = '/(?<any>\*+)|(?<one>\?)'
        . '|\[(?<negation>[!^]?)(?<members>(?:\[:\w+:]|[^]]|](?!\z))(?:\[:\w+:]|[^]])*)]'
        . '|\\\\(?<escaped>.)|(?<literal>[^*?[\\\\]+|.)/s';
    private const string BOUNDARY = "\0";
    private const string SEPARATORS = '/\A-|-\z|[. ]/';
    private const string UNMATCHABLE = '(?!)';

    private function __construct(private string $expression)
    {
    }

    public static function from(string $pattern): Glob
    {
        $character = '%s%s';
        $translated = preg_replace_callback(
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
        );
        $segments = explode(self::BOUNDARY, $translated);
        $template = '%s%s.*%s';
        $anywhere = '(?>.*?%s)';
        $head = array_shift($segments);
        $tail = array_pop($segments);

        if (is_null($tail)) {
            return new Glob(expression: $head);
        }

        $middle = array_map(static fn(string $segment): string => sprintf($anywhere, $segment), $segments);

        return new Glob(expression: sprintf($template, $head, implode('', $middle), $tail));
    }

    public function toExpression(): string
    {
        $template = '~%s~su';

        return @preg_match(sprintf($template, $this->expression), '') === false
            ? self::UNMATCHABLE
            : $this->expression;
    }
}
