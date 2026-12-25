<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use JsonSerializable;

final readonly class SelfSerialized implements JsonSerializable
{
    public function __construct(public string $sku)
    {
    }

    public function jsonSerialize(): SelfSerialized
    {
        return $this;
    }
}
