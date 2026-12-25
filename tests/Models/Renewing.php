<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use JsonSerializable;

final readonly class Renewing implements JsonSerializable
{
    public function jsonSerialize(): Renewing
    {
        return new Renewing();
    }
}
