<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

use Stringable;
use TinyBlocks\Logger\Exceptions\UnknownLogLevel;
use TinyBlocks\Logger\Internal\Payload\Marker;
use TinyBlocks\Logger\LogLevel;

final readonly class PsrLevel
{
    private function __construct(private string $text)
    {
    }

    public static function from(mixed $level): PsrLevel
    {
        return new PsrLevel(text: match (true) {
            $level instanceof LogLevel                                      => $level->value,
            is_int($level), is_string($level), $level instanceof Stringable => (string)$level,
            default                                                         => Marker::ofType(value: $level)
        });
    }

    public function toLogLevel(): LogLevel
    {
        $logLevel = LogLevel::tryFrom(strtoupper($this->text));

        if (is_null($logLevel)) {
            $template = 'Unknown log level: %s.';

            throw new UnknownLogLevel(message: sprintf($template, $this->text));
        }

        return $logLevel;
    }
}
