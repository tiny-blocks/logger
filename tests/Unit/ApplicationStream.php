<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

final class ApplicationStream
{
    use AlwaysOpened {
        open as stream_open;
    }

    private const string PROTOCOL = 'application';

    public static function openedWith(string $mode): mixed
    {
        if (!in_array(self::PROTOCOL, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::PROTOCOL, ApplicationStream::class);
        }

        $template = '%s://log';

        return fopen(sprintf($template, self::PROTOCOL), $mode);
    }
}
