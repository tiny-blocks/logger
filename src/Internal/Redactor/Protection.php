<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class Protection
{
    private function __construct(private array $stages, private Coverage $coverage)
    {
    }

    public static function from(array $redactions): Protection
    {
        $stages = array_reduce(
            $redactions,
            static fn(Stages $stages, Redaction $redaction): Stages => $stages->followedBy(redaction: $redaction),
            Stages::none()
        );
        $coverage = $stages->coverage();

        return $stages->isSingle()
            ? new Protection(stages: [], coverage: $coverage)
            : new Protection(
                stages: $stages->among(every: $coverage)->sequence(),
                coverage: new ObjectCoverage(coverage: $coverage)
            );
    }

    public static function none(): Protection
    {
        return new Protection(stages: [], coverage: new NoCoverage());
    }

    public function applyTo(array $payload): array
    {
        $redacted = array_reduce(
            $this->stages,
            static fn(array $carry, Redaction $redaction): array => $redaction->redact($carry),
            $payload
        );

        return PayloadWalk::opening()->from(payload: $redacted, coverage: $this->coverage);
    }
}
