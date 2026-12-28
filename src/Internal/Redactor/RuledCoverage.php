<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

final class RuledCoverage implements Coverage
{
    private const int MAXIMUM_PLANS = 512;

    private array $plans = [];
    private array $plansByOutcomes = [];
    private ?Positions $positions = null;

    public function __construct(private readonly Rules $rules, private readonly Coverages $coverages)
    {
    }

    public function over(PayloadWalk $walk, int $depth, array $payload): array
    {
        $written = [];

        foreach ($payload as $key => $value) {
            $plan = $this->planOf(key: $key);

            if ($plan->effect === Effect::REMOVED) {
                continue;
            }

            $written[$key] = match (true) {
                is_scalar($value) => $plan->rendered(value: $value),
                is_array($value)  => $walk->branch(
                    key: $key,
                    depth: $depth,
                    level: $plan->within,
                    payload: $payload
                ),
                default           => $walk->opaque(plan: $plan, depth: $depth, value: $value)
            };
        }

        return $written;
    }

    public function forget(): void
    {
        $this->plans = [];
        $this->plansByOutcomes = [];
    }

    public function planOf(int|string $key): FieldPlan
    {
        $name = $key;

        if (is_int($key)) {
            $this->positions ??= Positions::under(rules: $this->rules);
            $name = $this->positions->keyOf(position: $key);
        }

        return ($this->plans[$name] ?? $this->planned(field: FieldName::from(key: $name)));
    }

    public function planned(FieldName $field): FieldPlan
    {
        $outcomes = $this->rules->outcomesOf(field: $field);
        $identity = $outcomes->identity();
        $plan = ($this->plansByOutcomes[$identity] ?? null);

        if (is_null($plan)) {
            $within = $this->coverages->of(rules: $outcomes->within());
            $plan = FieldPlan::from(within: $within, outcomes: $outcomes);
            $this->plansByOutcomes[$identity] = $plan;
        }

        if ($field->isLong()) {
            return $plan;
        }

        if (count($this->plans) >= self::MAXIMUM_PLANS) {
            $this->plans = [];
        }

        $this->plans[$field->key] = $plan;

        return $plan;
    }
}
