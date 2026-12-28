<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final readonly class Outcomes
{
    private function __construct(private array $outcomes)
    {
    }

    public static function from(array $outcomes): Outcomes
    {
        return new Outcomes(outcomes: $outcomes);
    }

    public function within(): Rules
    {
        return Rules::of(...array_map(static fn(Outcome $outcome): Rule => $outcome->within, $this->outcomes));
    }

    public function contents(): array
    {
        return array_reduce(
            array_merge(...array_map(static fn(Outcome $outcome): array => $outcome->contents, $this->outcomes)),
            static fn(array $earlier, ScopedRedaction $redaction): array => [
                ...$earlier,
                $redaction->following(...$earlier)
            ],
            []
        );
    }

    public function identity(): string
    {
        return implode(',', array_map(spl_object_id(...), $this->outcomes));
    }

    public function strongest(): Effect
    {
        return array_reduce(
            $this->outcomes,
            static fn(Effect $effect, Outcome $outcome): Effect => $effect->strongest(other: $outcome->effect),
            Effect::KEPT
        );
    }

    public function renderings(): array
    {
        return array_merge(...array_map(
            static fn(Outcome $outcome): array => $outcome->renderings,
            $this->outcomes
        ));
    }
}
