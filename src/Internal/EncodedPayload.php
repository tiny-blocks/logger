<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

final readonly class EncodedPayload
{
    private const int FLAGS = (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

    private function __construct(private array $payload)
    {
    }

    public static function from(array $payload): EncodedPayload
    {
        return new EncodedPayload(payload: $payload);
    }

    public function toString(): string
    {
        return json_encode($this->payload, (self::FLAGS | JSON_THROW_ON_ERROR));
    }
}
