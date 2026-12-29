<?php

declare(strict_types=1);

namespace TinyBlocks\Logger;

use Psr\Log\LoggerTrait;
use Stringable;
use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Exceptions\UnknownLogLevel;
use TinyBlocks\Logger\Exceptions\UnwritableStream;
use TinyBlocks\Logger\Internal\EntryWriter;

/**
 * Structured logger that writes redacted, formatted log entries to a stream.
 */
final readonly class StreamLogger implements Logger
{
    use LoggerTrait;

    private function __construct(private EntryWriter $writer, private ?Correlation $correlation)
    {
    }

    /**
     * Creates a StreamLogger from what its builder describes.
     *
     * @param StreamLoggerBuilder $builder The stream, correlation, line format, component, level, and redactions.
     * @return StreamLogger The created logger instance.
     * @throws UnwritableStream If the stream is not an open and writable stream.
     * @throws MalformedTemplate If the format template can never be rendered.
     */
    public static function from(StreamLoggerBuilder $builder): StreamLogger
    {
        return new StreamLogger(
            writer: EntryWriter::from(builder: $builder),
            correlation: $builder->correlation
        );
    }

    /**
     * Creates a StreamLoggerBuilder.
     *
     * @return StreamLoggerBuilder A new builder for configuring a StreamLogger.
     */
    public static function builder(): StreamLoggerBuilder
    {
        return StreamLoggerBuilder::default();
    }

    /**
     * Writes a log entry to the stream when its severity reaches the configured minimum level.
     *
     * @param mixed $level The severity, as a {@see LogLevel} or as text in any letter case.
     * @param string|Stringable $message The message key identifying the event.
     * @param array<string, mixed> $context The context data carried by the entry.
     * @throws UnknownLogLevel If the level is outside the supported PSR-3 set.
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->writer->write(
            level: $level,
            context: $context,
            message: $message,
            correlation: $this->correlation
        );
    }

    public function withCorrelation(Correlation $correlation): StreamLogger
    {
        return new StreamLogger(writer: $this->writer, correlation: $correlation);
    }
}
