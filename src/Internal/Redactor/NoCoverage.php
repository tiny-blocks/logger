<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\Marker;
use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

final readonly class NoCoverage implements Coverage
{
    private FieldPlan $plan;

    public function __construct()
    {
        $this->plan = FieldPlan::untouched(within: $this);
    }

    public function over(PayloadWalk $walk, int $depth, array $payload): array
    {
        $written = [];

        foreach ($payload as $key => $value) {
            $written[$key] = match (true) {
                is_float($value)  => Marker::unlessFinite(value: $value),
                is_scalar($value) => $value,
                is_array($value)  => $walk->branch(key: $key, depth: $depth, payload: $payload, coverage: $this),
                default           => $walk->opaque(plan: $this->plan, depth: $depth, value: $value)
            };
        }

        return $written;
    }

    public function planOf(int|string $key): FieldPlan
    {
        return $this->plan;
    }
}
