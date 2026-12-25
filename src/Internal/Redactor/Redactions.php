<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Logger\Redactions\Redaction;

/**
 * @extends Collection<Redaction>
 */
final class Redactions extends Collection
{
    public function merged(): Redactions
    {
        return Redactions::createFrom(
            elements: $this->reduce(
                accumulator: static function (array $merged, Redaction $redaction): array {
                    $core = $redaction instanceof ComposedRedaction ? $redaction->core() : $redaction;
                    $last = array_last($merged);

                    if ($core instanceof RuleSet && $last instanceof RuleSet) {
                        $merged[array_key_last($merged)] = $last->merge(other: $core);

                        return $merged;
                    }

                    return [...$merged, $core];
                },
                initial: [RuleSet::empty()]
            )
        );
    }

    public function applyTo(array $payload): array
    {
        return $this->reduce(
            accumulator: static fn(array $carry, Redaction $redaction): array => $redaction->redact(payload: $carry),
            initial: $payload
        );
    }

    public function ruleSet(): RuleSet
    {
        return $this->reduce(
            accumulator: static fn(RuleSet $rules, Redaction $redaction): RuleSet => $redaction instanceof RuleSet
                ? $rules->merge(other: $redaction)
                : $rules,
            initial: RuleSet::empty()
        );
    }
}
