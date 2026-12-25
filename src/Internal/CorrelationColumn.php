<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

use TinyBlocks\Logger\Correlation;

final readonly class CorrelationColumn
{
    private const string FIELD = 'correlation_id';

    private function __construct(private string $value)
    {
    }

    public static function from(array $context, array $payload, ?Correlation $correlation): CorrelationColumn
    {
        $received = ($context[self::FIELD] ?? null);
        $written = ($payload[self::FIELD] ?? null);

        return new CorrelationColumn(value: match (true) {
            !is_null($correlation)                      => $correlation->correlationId,
            is_string($received) && is_string($written) => $written,
            default                                     => ''
        });
    }

    public function toString(): string
    {
        return $this->value;
    }
}
