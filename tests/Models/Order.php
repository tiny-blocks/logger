<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

final class Order
{
    public mixed $related = null;

    public function __construct(public mixed $customer)
    {
    }

    public function relateTo(mixed $related): Order
    {
        $this->related = $related;

        return $this;
    }
}
