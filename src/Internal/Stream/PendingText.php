<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Stream;

use TinyBlocks\Time\Deadline;
use TinyBlocks\Time\Elapsed;
use TinyBlocks\Time\SystemMonotonicClock;

final readonly class PendingText
{
    private const int SLICE_IN_BYTES = 65536;
    private const int PATIENCE_IN_NANOSECONDS = 100000000;

    public function __construct(private string $content, private mixed $resource)
    {
    }

    public function deliverFrom(int $offset): void
    {
        $length = strlen($this->content);
        $deadline = Deadline::after(
            clock: new SystemMonotonicClock(),
            limit: Elapsed::fromNanoseconds(nanoseconds: self::PATIENCE_IN_NANOSECONDS)
        );

        while ($offset !== $length) {
            $wait = $deadline->remaining()->toMicroseconds();
            $readable = null;
            $writable = [$this->resource];
            $exceptional = null;

            @stream_select($readable, $writable, $exceptional, 0, $wait);

            $accepted = fwrite($this->resource, substr($this->content, $offset, self::SLICE_IN_BYTES));
            $offset = match (true) {
                $accepted === false, $wait === 0 => $length,
                default                          => ($offset + $accepted)
            };
        }
    }
}
