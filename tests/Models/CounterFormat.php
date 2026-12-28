<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;

final readonly class CounterFormat implements MetricFormat
{
    public function format(Metric $measurement): array
    {
        return [$measurement->name->value => $measurement->value];
    }
}
