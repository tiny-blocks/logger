<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

final class RuledCoverage implements Coverage
{
    private const int MAXIMUM_PLANS = 512;

    private array $plans = [];
    private array $plansByMention = [];
    private readonly Positions $positions;

    public function __construct(private readonly Rules $rules, private readonly Coverages $coverages)
    {
        $this->positions = Positions::under(rules: $rules);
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
                    payload: $payload,
                    coverage: $plan->within
                ),
                default           => $walk->opaque(plan: $plan, depth: $depth, value: $value)
            };
        }

        return $written;
    }

    public function forget(): void
    {
        $this->plans = [];
        $this->plansByMention = [];
    }

    public function planOf(int|string $key): FieldPlan
    {
        $name = is_int($key) ? $this->positions->keyOf(position: $key) : $key;

        return ($this->plans[$name] ?? $this->planned(field: FieldName::from(key: $name)));
    }

    public function planned(FieldName $field): FieldPlan
    {
        $mention = $this->rules->mentionOf(field: $field);
        $plan = ($this->plansByMention[$mention] ?? null);

        if (is_null($plan)) {
            $outcomes = $this->rules->outcomesOf(field: $field);
            $within = $this->coverages->of(rules: $outcomes->within());
            $plan = FieldPlan::from(within: $within, outcomes: $outcomes);
            $this->plansByMention[$mention] = $plan;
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
