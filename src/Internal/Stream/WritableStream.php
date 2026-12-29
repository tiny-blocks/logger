<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Stream;

use TinyBlocks\Logger\Exceptions\UnwritableStream;

final readonly class WritableStream
{
    private const array KINDS = ['stream', 'persistent stream'];
    private const array SOURCES_WITH_UNRELIABLE_MODE = [['PHP', 'STDIO'], ['user-space', 'user-space']];

    private function __construct(public mixed $resource)
    {
    }

    public static function from(mixed $resource): WritableStream
    {
        if (!is_resource($resource) || !in_array(get_resource_type($resource), self::KINDS, true)) {
            throw new UnwritableStream(received: get_debug_type($resource));
        }

        $opening = (@stream_get_meta_data($resource) + ['wrapper_type' => '']);
        $source = [$opening['wrapper_type'], $opening['stream_type']];
        $isForReading = str_starts_with($opening['mode'], 'r') && !str_contains($opening['mode'], '+');

        if ($isForReading && !in_array($source, self::SOURCES_WITH_UNRELIABLE_MODE, true)) {
            throw new UnwritableStream(received: 'read-only stream');
        }

        return new WritableStream(resource: $resource);
    }
}
