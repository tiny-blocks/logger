<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class FieldMatcher
{
    private const string NUMERIC = '/\A(?:\[[^\]]*\]|[\d*?_\\\\-])*\z/';
    private const string WILDCARD_CHARACTERS = '*?[';

    private array $names;
    private string $expression;

    public function __construct(private array $fields)
    {
        $names = [];
        $globs = [];

        foreach ($fields as $field) {
            $pattern = (string)$field;

            if (strpbrk($pattern, self::WILDCARD_CHARACTERS) === false) {
                $names[FieldName::from(key: $pattern)->value] = $pattern;
                continue;
            }

            $globs[] = Glob::from(pattern: $pattern)->toExpression();
        }

        $template = '~\A(?:%s)\z~su';
        $this->names = $names;
        $this->expression = $globs === [] ? '' : sprintf($template, implode('|', $globs));
    }

    public function matches(FieldName $field): bool
    {
        return isset($this->names[$field->value])
            || ($this->expression !== '' && preg_match($this->expression, $field->value) === 1);
    }

    public function coversNumbers(): bool
    {
        return array_any(
            $this->fields,
            static fn(mixed $field): bool => preg_match(self::NUMERIC, (string)$field) === 1
        );
    }
}
