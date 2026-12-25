<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use Throwable;

final readonly class ThrowableSummary
{
    private const int MAXIMUM_CHAIN = 10;

    private function __construct(private int $position, private Throwable $throwable)
    {
    }

    public static function from(Throwable $throwable): ThrowableSummary
    {
        return new ThrowableSummary(position: 1, throwable: $throwable);
    }

    public function toArray(): array
    {
        $template = '%s:%d';
        $previous = $this->throwable->getPrevious();
        $summary = [
            'class'   => get_debug_type($this->throwable),
            'message' => $this->throwable->getMessage(),
            'code'    => $this->throwable->getCode(),
            'file'    => sprintf($template, $this->throwable->getFile(), $this->throwable->getLine())
        ];

        return match (true) {
            is_null($previous)                     => $summary,
            $this->position >= self::MAXIMUM_CHAIN => [
                ...$summary,
                'previous' => Marker::MORE_EXCEPTIONS->value
            ],
            default                                => [
                ...$summary,
                'previous' => new ThrowableSummary(position: ($this->position + 1), throwable: $previous)->toArray()
            ]
        };
    }
}
