<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use JsonSerializable;
use LogicException;

final readonly class Unserializable implements JsonSerializable
{
    public function jsonSerialize(): mixed
    {
        throw new LogicException('hunter2');
    }
}
