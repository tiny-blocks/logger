<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

enum Effect: int
{
    case KEPT = 0;
    case HIDDEN = 1;
    case CONCEALED = 2;
    case REMOVED = 3;

    public function strongest(Effect $other): Effect
    {
        return Effect::from(max($this->value, $other->value));
    }
}
