<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

use Stringable;
use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Internal\Line\EntryLine;
use TinyBlocks\Logger\Internal\Metrics\MetricWriter;
use TinyBlocks\Logger\Internal\Redactor\Protection;
use TinyBlocks\Logger\Internal\Stream\LogStream;
use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Logger\Metrics\MetricFormat;
use TinyBlocks\Logger\StreamLoggerBuilder;

final readonly class EntryWriter
{
    private function __construct(
        private EntryLine $line,
        private LogStream $stream,
        private Protection $protection,
        private LogLevel $minimumLevel
    ) {
    }

    public static function from(StreamLoggerBuilder $builder): EntryWriter
    {
        return new EntryWriter(
            line: $builder->line->withComponent(component: $builder->component),
            stream: LogStream::from(resource: $builder->stream),
            protection: Protection::from(redactions: $builder->redactions),
            minimumLevel: $builder->minimumLevel
        );
    }

    public function write(
        mixed $level,
        array $context,
        string|Stringable $message,
        ?Correlation $correlation
    ): void {
        $logLevel = LogLevel::fromPsrLevel(level: $level);

        if (!$logLevel->isAtLeast(threshold: $this->minimumLevel)) {
            return;
        }

        $payload = $this->protection->applyTo(payload: $context);
        $formatted = $this->line->format(
            key: (string)$message,
            level: $logLevel,
            payload: $payload,
            correlation: CorrelationColumn::from(context: $context, payload: $payload, correlation: $correlation)
        );

        $this->stream->write(content: $formatted);
    }

    public function metricWriter(MetricFormat $format, string $component): MetricWriter
    {
        return new MetricWriter(
            format: $format,
            stream: $this->stream,
            component: $component,
            protection: $this->protection
        );
    }
}
