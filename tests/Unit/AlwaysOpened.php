<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

trait AlwaysOpened
{
    public mixed $context;

    public function open(): bool
    {
        return true;
    }
}
