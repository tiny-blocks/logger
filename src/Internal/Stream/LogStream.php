<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Stream;

final readonly class LogStream
{
    private mixed $resource;

    private function __construct(mixed $resource)
    {
        $this->resource = $resource;
    }

    public static function from(mixed $resource = null): LogStream
    {
        if (!is_null($resource)) {
            return new LogStream(resource: $resource);
        }

        $fallback = fopen('php://stderr', 'wb');

        return new LogStream(resource: $fallback);
    }

    public function write(string $content): void
    {
        $accepted = fwrite($this->resource, $content);

        if (
            $accepted !== false
            && $accepted !== strlen($content)
            && !@stream_get_meta_data($this->resource)['blocked']
        ) {
            new PendingText(content: $content, resource: $this->resource)->deliverFrom(offset: $accepted);
        }
    }
}
