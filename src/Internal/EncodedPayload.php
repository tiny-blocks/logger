<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

final readonly class EncodedPayload
{
    private const int FLAGS = (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    private const string RAW_CONTROL = '/\x7F|\xC2[\x80-\x9F]/';

    private function __construct(private array $payload)
    {
    }

    public static function from(array $payload): EncodedPayload
    {
        return new EncodedPayload(payload: $payload);
    }

    public function toLine(): string
    {
        $template = '%s%s';

        return sprintf($template, $this->toString(), PHP_EOL);
    }

    public function toString(): string
    {
        return (string)preg_replace_callback(
            self::RAW_CONTROL,
            static fn(array $match): string => UnicodeEscape::from(character: $match[0])->toString(),
            json_encode($this->payload, (self::FLAGS | JSON_THROW_ON_ERROR))
        );
    }
}
