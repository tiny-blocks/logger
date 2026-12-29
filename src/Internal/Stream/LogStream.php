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

    public static function from(mixed $resource): LogStream
    {
        $stream = WritableStream::from(resource: ($resource ?? fopen('php://stderr', 'wb')));

        return new LogStream(resource: $stream->resource);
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
