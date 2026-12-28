<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Internal\Payload\Visits;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class OpenedLevel implements Level
{
    public function __construct(
        private Coverage $every,
        private Level $level,
        private Visits $visits,
        private FieldPlan $preceding,
        private Redaction $redaction
    ) {
    }

    public function over(PayloadWalk $walk, int $depth, array $payload): array
    {
        $preceded = $this->preceding->within->over(
            walk: PayloadWalk::keeping(visits: $this->visits),
            depth: $depth,
            payload: $this->preceding->contentOf(
                every: $this->every,
                visits: $this->visits,
                content: $payload
            )
        );

        return $this->level->over(walk: $walk, depth: $depth, payload: $this->redaction->redact($preceded));
    }
}
