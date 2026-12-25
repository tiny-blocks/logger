<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use Closure;

final class Visits
{
    private const int REPEATS = 10000;

    private array $open = [];
    private array $seen = [];
    private int $repeats = 0;

    public function visit(Closure $reading, int|string $identity): mixed
    {
        if (isset($this->open[$identity])) {
            return Marker::RECURSION->value;
        }

        if (isset($this->seen[$identity])) {
            $this->repeats++;
        }

        if ($this->repeats > self::REPEATS) {
            return Marker::REPEATED->value;
        }

        $this->open[$identity] = $identity;
        $this->seen[$identity] = $identity;
        $written = $reading();
        unset($this->open[$identity]);

        return $written;
    }
}
