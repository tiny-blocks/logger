<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Internal\Payload\Visits;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class ScopedCoverage implements Coverage
{
    public function __construct(
        private Coverage $every,
        private FieldMatcher $scope,
        private Visits $visits,
        private Coverage $preceding,
        private Redaction $redaction
    ) {
    }

    public function over(PayloadWalk $walk, int $depth, array $payload): array
    {
        return $walk->nested(depth: $depth, payload: $payload, coverage: $this);
    }

    public function planOf(int|string $key): FieldPlan
    {
        $ruled = $this->every->planOf(key: $key);
        $preceding = $this->preceding->planOf(key: $key);
        $nested = clone($this, ['every' => $ruled->within, 'preceding' => $preceding->within]);

        if (!$this->scope->matches(field: FieldName::from(key: $key))) {
            return FieldPlan::closed(within: $nested);
        }

        $redaction = $this->redaction instanceof ScopedRedaction
            ? $this->redaction->among(every: $ruled->within)->after(preceding: $preceding->within)
            : $this->redaction;
        $within = new CustomCoverage(coverage: $nested, redaction: $redaction);

        return $ruled->effect === Effect::CONCEALED
            ? FieldPlan::closed(within: $within)
            : FieldPlan::opened(
                opened: new OpenedLevel(
                    every: $ruled->within,
                    level: $nested,
                    visits: $this->visits,
                    preceding: $preceding,
                    redaction: $redaction
                ),
                within: $within
            );
    }
}
