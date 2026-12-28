<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class CustomCoverage implements Coverage
{
    public function __construct(private Coverage $coverage, private Redaction $redaction)
    {
    }

    public function over(PayloadWalk $walk, int $depth, array $payload): array
    {
        return $this->redaction->redact($walk->nested(depth: $depth, payload: $payload, coverage: $this));
    }

    public function planOf(int|string $key): FieldPlan
    {
        return $this->coverage->planOf(key: $key);
    }
}
