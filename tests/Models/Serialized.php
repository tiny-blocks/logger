<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use JsonSerializable;

final readonly class Serialized implements JsonSerializable
{
    public function __construct(private mixed $content)
    {
    }

    public function jsonSerialize(): mixed
    {
        return $this->content;
    }
}
