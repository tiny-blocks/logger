<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Redaction;

final readonly class Stages
{
    private function __construct(private Rules $rules, private array $closed, private Rules $pending)
    {
    }

    public static function none(): Stages
    {
        return new Stages(rules: Rules::of(), closed: [], pending: Rules::of());
    }

    public function among(Coverage $every): Stages
    {
        return new Stages(
            rules: $this->rules,
            closed: array_map(
                static fn(Redaction $stage): Redaction => $stage instanceof ScopedRedaction
                    ? $stage->among(every: $every)
                    : $stage,
                $this->closed
            ),
            pending: $this->pending
        );
    }

    public function coverage(): Coverage
    {
        return RuleSet::from(rules: $this->rules)->coverage;
    }

    public function isSingle(): bool
    {
        return $this->closed === [];
    }

    public function sequence(): array
    {
        return !$this->isSingle() && $this->pending->isEmpty()
            ? $this->closed
            : [...$this->closed, RuleSet::from(rules: $this->pending)];
    }

    public function followedBy(Redaction $redaction): Stages
    {
        $core = $redaction instanceof ComposedRedaction ? $redaction->core() : $redaction;

        return match (true) {
            $core instanceof RuleSet         => new Stages(
                rules: $this->rules->merge(other: $core->rules),
                closed: $this->closed,
                pending: $this->pending->merge(other: $core->rules)
            ),
            $core instanceof ScopedRedaction => new Stages(
                rules: $this->rules->merge(other: Rules::of($core->rule())),
                closed: [...$this->sequence(), $core->after(preceding: $this->coverage())],
                pending: Rules::of()
            ),
            default                          => new Stages(
                rules: $this->rules,
                closed: [...$this->sequence(), $core],
                pending: Rules::of()
            )
        };
    }
}
