<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

final readonly class Protection
{
    private function __construct(private Redactions $stages, private Coverage $coverage)
    {
    }

    public static function from(Redactions $redactions): Protection
    {
        $stages = $redactions->merged();
        $coverage = $stages->ruleSet()->coverage;

        return $stages->count() === 1
            ? new Protection(stages: Redactions::createFromEmpty(), coverage: $coverage)
            : new Protection(stages: $stages, coverage: new ObjectCoverage(coverage: $coverage));
    }

    public static function none(): Protection
    {
        return Protection::from(redactions: Redactions::createFromEmpty());
    }

    public function applyTo(array $payload): array
    {
        return PayloadWalk::opening()->from(
            payload: $this->stages->applyTo(payload: $payload),
            coverage: $this->coverage
        );
    }
}
