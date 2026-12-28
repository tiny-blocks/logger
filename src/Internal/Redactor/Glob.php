<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class Glob
{
    private const string ANY_TEXT = '*';
    private const string SHELL_SYNTAX = '?[\\';

    private function __construct(private array $segments)
    {
    }

    public static function from(string $pattern): Glob
    {
        if (strpbrk($pattern, self::SHELL_SYNTAX) !== false) {
            return new Glob(segments: ShellPattern::from(pattern: $pattern)->segments());
        }

        return new Glob(segments: array_map(
            static fn(string $literal): string => preg_quote($literal, '~'),
            explode(self::ANY_TEXT, FieldName::from(key: $pattern)->value)
        ));
    }

    public function toExpression(): string
    {
        $count = count($this->segments);
        $head = array_first($this->segments);
        $tail = array_last($this->segments);

        if ($count === 1) {
            $template = '\A%s\z';

            return sprintf($template, $head);
        }

        $middle = array_slice($this->segments, 1, -1);

        if ($count === 3 && $head === '' && $tail === '') {
            return $middle[0];
        }

        $anywhere = '(?>.*?%s)';
        $template = '\A%s%s.*%s\z';

        return sprintf(
            $template,
            $head,
            implode('', array_map(static fn(string $segment): string => sprintf($anywhere, $segment), $middle)),
            $tail
        );
    }
}
