<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Line;

use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Internal\CorrelationColumn;
use TinyBlocks\Logger\LogLevel;

/**
 * The shape an entry takes when it is written.
 */
interface EntryLine
{
    /**
     * Renders one entry, line break included.
     *
     * @param string $key The message key identifying the event.
     * @param LogLevel $level The severity the entry was logged at.
     * @param array<int|string, mixed> $payload The context data, already redacted.
     * @param CorrelationColumn $correlation The correlation identifier of the entry.
     * @return string The text to write.
     */
    public function format(string $key, LogLevel $level, array $payload, CorrelationColumn $correlation): string;

    /**
     * Returns a copy of the EntryLine with the component replaced.
     *
     * @param string $component The component name identifying the log source.
     * @return EntryLine A copy with the component set.
     * @throws MalformedTemplate If the line follows a template that can never be rendered.
     */
    public function withComponent(string $component): EntryLine;
}
