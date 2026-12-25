<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use ArrayIterator;
use ArrayObject;
use Closure;

final readonly class VisibleProperties
{
    private const string HIDDEN_PREFIX = "\0";

    private function __construct(private object $object)
    {
    }

    public static function from(object $object): VisibleProperties
    {
        return new VisibleProperties(object: $object);
    }

    public function toArray(): array
    {
        $elements = array_filter(
            $this->object instanceof Closure ? [] : (array)$this->object,
            static fn(int|string $name): bool => !str_starts_with((string)$name, self::HIDDEN_PREFIX),
            ARRAY_FILTER_USE_KEY
        );

        return $this->object instanceof ArrayObject || $this->object instanceof ArrayIterator
            ? $elements
            : (get_object_vars($this->object) + $elements);
    }
}
