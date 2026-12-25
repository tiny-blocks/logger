<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use JsonSerializable;
use Throwable;

final readonly class SerializedObject
{
    private function __construct(public mixed $content)
    {
    }

    public static function from(mixed $content, int $handovers): SerializedObject
    {
        if (!$content instanceof JsonSerializable || $content instanceof Throwable) {
            return new SerializedObject(content: $content);
        }

        $serialized = $handovers === 0 ? Marker::RECURSION->value : $content->jsonSerialize();

        return $serialized === $content
            ? new SerializedObject(content: $content)
            : SerializedObject::from(content: $serialized, handovers: ($handovers - 1));
    }
}
