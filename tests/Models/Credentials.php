<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

final readonly class Credentials
{
    public function __construct(public string $user, public string $password)
    {
    }
}
