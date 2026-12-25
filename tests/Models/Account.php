<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

final readonly class Account
{
    public function __construct(private string $pin, public string $user)
    {
    }

    public function admits(string $pin): bool
    {
        return hash_equals($this->pin, $pin);
    }
}
