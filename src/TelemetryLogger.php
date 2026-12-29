<?php

declare(strict_types=1);

namespace TinyBlocks\Logger;

use Psr\Log\LoggerTrait;
use Stringable;
use TinyBlocks\Logger\Exceptions\DuplicateMetricIdentifier;
use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Exceptions\RedactedDimension;
use TinyBlocks\Logger\Exceptions\UnboundedDimension;
use TinyBlocks\Logger\Exceptions\UnknownLogLevel;
use TinyBlocks\Logger\Exceptions\UnwritableStream;
use TinyBlocks\Logger\Internal\EntryWriter;
use TinyBlocks\Logger\Internal\Metrics\MetricWriter;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;

/**
 * A structured logger that also publishes metrics, on the same stream.
 *
 * <p>Two kinds of record travel here, and they never share a line. An entry is narrative and carries
 * a severity. A metric is a measurement and carries none, so a threshold raised to quiet the logs
 * does not stop a series. What the logger knows about itself rides on both, which is what lets a
 * series be traced back to the surrounding entries.</p>
 * <p>Build a {@see StreamLogger} instead when nothing is measured. This type exists so that
 * having metrics is a choice made once, where the logger is assembled, and not an argument repeated
 * at every call.</p>
 */
final readonly class TelemetryLogger implements Logger
{
    use LoggerTrait;

    private function __construct(
        private EntryWriter $entries,
        private MetricWriter $metrics,
        private ?Correlation $correlation
    ) {
    }

    /**
     * Creates a TelemetryLogger from what its builder describes.
     *
     * @param TelemetryLoggerBuilder $builder The metric format, plus everything the log side takes.
     * @return TelemetryLogger The created logger instance.
     * @throws UnwritableStream If the stream is not an open and writable stream.
     * @throws MalformedTemplate If the format template can never be rendered.
     */
    public static function from(TelemetryLoggerBuilder $builder): TelemetryLogger
    {
        $entries = EntryWriter::from(builder: $builder->logger);

        return new TelemetryLogger(
            entries: $entries,
            metrics: $entries->metricWriter(format: $builder->format, component: $builder->logger->component),
            correlation: $builder->logger->correlation
        );
    }

    /**
     * Creates a TelemetryLoggerBuilder around the format that renders every metric it writes.
     *
     * <p>The format is taken here rather than at build time because a logger of this kind without one
     * has nothing to measure with, and an object that cannot be valid should not be reachable.</p>
     *
     * @param MetricFormat $format The format rendering a metric for the backend that reads it.
     * @return TelemetryLoggerBuilder A new builder for configuring a TelemetryLogger.
     */
    public static function builder(MetricFormat $format): TelemetryLoggerBuilder
    {
        return TelemetryLoggerBuilder::from(format: $format);
    }

    /**
     * Writes a log entry when its severity reaches the configured minimum level.
     *
     * @param mixed $level The severity, as a {@see LogLevel} or as text in any letter case.
     * @param string|Stringable $message The message key identifying the event.
     * @param array<string, mixed> $context The context data carried by the entry.
     * @throws UnknownLogLevel If the level is outside the supported PSR-3 set.
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->entries->write(
            level: $level,
            context: $context,
            message: $message,
            correlation: $this->correlation
        );
    }

    /**
     * Writes a metric, in the shape the configured format renders it.
     *
     * @param Metric $metric The metric to write.
     * @throws UnboundedDimension If the metric declares a dimension the format refuses.
     * @throws RedactedDimension If a redaction covers the value of a dimension.
     * @throws DuplicateMetricIdentifier If the metric or a dimension is named <code>component</code> or
     * <code>correlation_id</code>, the two fields the logger fills.
     */
    public function metric(Metric $metric): void
    {
        $this->metrics->write(metric: $metric, correlation: $this->correlation);
    }

    public function withCorrelation(Correlation $correlation): TelemetryLogger
    {
        return new TelemetryLogger(entries: $this->entries, metrics: $this->metrics, correlation: $correlation);
    }
}
