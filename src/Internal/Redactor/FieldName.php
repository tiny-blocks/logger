<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class FieldName
{
    private const int LONG = 64;
    private const string WORD_BOUNDARY = '/(?<=[A-Z])(?=[A-Z][a-z])|(?<=[a-z\d])(?=[A-Z])/';

    private function __construct(public int|string $key, public string $value)
    {
    }

    public static function from(int|string $key): FieldName
    {
        $words = preg_replace(self::WORD_BOUNDARY, '_', (string)$key);

        return new FieldName(key: $key, value: mb_strtolower(strtr($words, '-. ', '___'), 'UTF-8'));
    }

    public function isLong(): bool
    {
        return strlen((string)$this->key) > self::LONG;
    }

    public function isPosition(): bool
    {
        return is_int($this->key);
    }
}
