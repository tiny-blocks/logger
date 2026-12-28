<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Metrics;

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Exceptions\RedactedDimension;
use TinyBlocks\Logger\Internal\CorrelationColumn;
use TinyBlocks\Logger\Internal\Redactor\Protection;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricDimension;
use TinyBlocks\Logger\Metrics\MetricField;
use TinyBlocks\Logger\Metrics\MetricFormat;

final readonly class ProtectedMetric
{
    private function __construct(private Metric $metric)
    {
    }

    public static function from(
        Metric $metric,
        string $component,
        Protection $protection,
        ?Correlation $correlation
    ): ProtectedMetric {
        $fields = array_map(static fn(MetricField $field): string|int|float => $field->value, $metric->fields);
        $dimensions = array_map(
            static fn(MetricDimension $dimension): string => $dimension->value,
            $metric->dimensions
        );
        $readable = array_filter($protection->applyTo(payload: $dimensions), is_scalar(...));
        $covered = array_key_first(array_diff_assoc($dimensions, $readable));

        if (!is_null($covered)) {
            throw new RedactedDimension(dimension: (string)$covered);
        }

        $redacted = $protection->applyTo(payload: $fields);
        $identifier = CorrelationColumn::from(context: $fields, payload: $redacted, correlation: $correlation);
        $written = array_filter(
            $redacted,
            static fn(mixed $value): bool => is_string($value) || is_int($value) || is_float($value)
        );
        $written['component'] = $component === '' ? ($written['component'] ?? '') : $component;
        $written['correlation_id'] = $identifier->toString();
        $identified = $metric->withoutFields();

        foreach ($written as $name => $value) {
            $identified = $identified->withField(name: (string)$name, value: $value);
        }

        return new ProtectedMetric(metric: $identified);
    }

    public function renderedBy(MetricFormat $format): array
    {
        return $format->format($this->metric);
    }
}
