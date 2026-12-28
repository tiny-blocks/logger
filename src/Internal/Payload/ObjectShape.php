<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

enum ObjectShape: string
{
    case MAP = 'MAP';
    case PLAIN = 'PLAIN';

    public function shape(mixed $written): mixed
    {
        return $this === self::MAP && is_array($written) && array_is_list($written) ? (object)$written : $written;
    }
}
