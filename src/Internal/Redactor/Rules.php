<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Collection\Collection;

/**
 * @extends Collection<Rule>
 */
final class Rules extends Collection
{
    public function identity(): string
    {
        return $this
            ->map(transformations: static fn(Rule $rule): int => spl_object_id($rule))
            ->joinToString(separator: ',');
    }

    public function mentionOf(FieldName $field): string
    {
        $mentions = $this->reduce(
            accumulator: static function (array $mentions, Rule $rule) use ($field): array {
                $mentions[] = $rule->mentions(field: $field);

                return $mentions;
            },
            initial: [$field->isPosition()]
        );

        return implode(',', $mentions);
    }

    public function outcomesOf(FieldName $field): Outcomes
    {
        return Outcomes::createFrom(
            elements: $this->map(transformations: static fn(Rule $rule): Outcome => $rule->outcomeOf(field: $field))
        );
    }

    public function coversNumbers(): bool
    {
        return !is_null($this->findBy(predicates: static fn(Rule $rule): bool => $rule->coversNumbers()));
    }
}
