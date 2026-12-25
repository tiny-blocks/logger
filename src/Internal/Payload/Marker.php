<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use Throwable;
use UnitEnum;

enum Marker: string
{
    case INFINITE = '[INF]';
    case TOO_DEEP = '[too deep]';
    case REPEATED = '[repeated too many times]';
    case RECURSION = '[recursion]';
    case NOT_A_NUMBER = '[NAN]';
    case MORE_EXCEPTIONS = '[more previous exceptions]';
    case NEGATIVE_INFINITE = '[-INF]';

    public static function ofEnum(UnitEnum $case): string
    {
        $template = '[%s::%s]';

        return sprintf($template, $case::class, $case->name);
    }

    public static function ofType(mixed $value): string
    {
        $template = '[%s]';

        return sprintf($template, get_debug_type($value));
    }

    public static function ofFailure(object $object, Throwable $failure): string
    {
        $template = '[%s raised %s]';

        return sprintf($template, get_debug_type($object), get_debug_type($failure));
    }

    public static function unlessFinite(bool|float|int|string $value): bool|float|int|string
    {
        return match (true) {
            !is_float($value) || is_finite($value) => $value,
            is_nan($value)                         => Marker::NOT_A_NUMBER->value,
            $value === INF                         => Marker::INFINITE->value,
            default                                => Marker::NEGATIVE_INFINITE->value
        };
    }
}
