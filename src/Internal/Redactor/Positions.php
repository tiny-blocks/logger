<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

enum Positions: string
{
    private const int FIRST = 0;

    case ALIKE = 'ALIKE';
    case DISTINCT = 'DISTINCT';

    public static function under(Rules $rules): Positions
    {
        return $rules->coversNumbers() ? Positions::DISTINCT : Positions::ALIKE;
    }

    public function keyOf(int $position): int
    {
        return $this === self::ALIKE ? self::FIRST : $position;
    }
}
