<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Metrics;

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Internal\Redactor\Protection;
use TinyBlocks\Logger\Internal\Stream\LogStream;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;

final readonly class MetricWriter
{
    public function __construct(
        private MetricFormat $format,
        private LogStream $stream,
        private string $component,
        private Protection $protection
    ) {
    }

    public function write(Metric $metric, ?Correlation $correlation): void
    {
        $line = MetricLine::from(
            format: $this->format,
            metric: $metric,
            component: $this->component,
            protection: $this->protection,
            correlationId: ($correlation->correlationId ?? '')
        );

        $this->stream->write(content: $line->toString());
    }
}
