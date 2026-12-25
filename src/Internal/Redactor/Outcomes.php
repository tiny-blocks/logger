<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Collection\Collection;

/**
 * @extends Collection<Outcome>
 */
final class Outcomes extends Collection
{
    public function within(): Rules
    {
        return Rules::createFrom(
            elements: $this->map(transformations: static fn(Outcome $outcome): Rule => $outcome->within)
        );
    }

    public function strongest(): Effect
    {
        return $this->reduce(
            accumulator: static fn(Effect $effect, Outcome $outcome): Effect => $effect->strongest(
                other: $outcome->effect
            ),
            initial: Effect::KEPT
        );
    }

    public function renderings(): array
    {
        return $this->reduce(
            accumulator: static fn(array $renderings, Outcome $outcome): array => [
                ...$renderings,
                ...$outcome->renderings
            ],
            initial: []
        );
    }
}
