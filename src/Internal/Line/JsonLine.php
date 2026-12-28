<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Line;

use DateTimeImmutable;
use DateTimeInterface;
use TinyBlocks\Logger\Internal\CorrelationColumn;
use TinyBlocks\Logger\Internal\EncodedPayload;
use TinyBlocks\Logger\LogLevel;

final readonly class JsonLine implements EntryLine
{
    private function __construct(private string $component)
    {
    }

    public static function create(): JsonLine
    {
        return new JsonLine(component: '');
    }

    public function format(string $key, LogLevel $level, array $payload, CorrelationColumn $correlation): string
    {
        return EncodedPayload::from(payload: [
            'time'           => new DateTimeImmutable()->format(DateTimeInterface::RFC3339_EXTENDED),
            'component'      => $this->component,
            'correlation_id' => $correlation->toString(),
            'level'          => $level->value,
            'key'            => $key,
            'data'           => array_is_list($payload) ? (object)$payload : $payload
        ])->toLine();
    }

    public function withComponent(string $component): JsonLine
    {
        return new JsonLine(component: $component);
    }
}
