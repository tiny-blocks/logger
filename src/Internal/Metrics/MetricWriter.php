<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Metrics;

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Internal\EncodedPayload;
use TinyBlocks\Logger\Internal\Redactor\Protection;
use TinyBlocks\Logger\Internal\Stream\LogStream;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;

final readonly class MetricWriter
{
    private Protection $unredacted;

    public function __construct(
        private MetricFormat $format,
        private LogStream $stream,
        private string $component,
        private Protection $protection
    ) {
        $this->unredacted = Protection::none();
    }

    public function write(Metric $metric, ?Correlation $correlation): void
    {
        $payload = ProtectedMetric::from(
            metric: $metric,
            component: $this->component,
            protection: $this->protection,
            correlation: $correlation
        )->renderedBy(format: $this->format);

        $encoded = EncodedPayload::from(payload: $this->unredacted->applyTo(payload: $payload));

        $this->stream->write(content: $encoded->toLine());
    }
}
