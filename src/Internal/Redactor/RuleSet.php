<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Internal\Payload\Visits;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class RuleSet implements Redaction
{
    public Coverage $coverage;

    private function __construct(public Rules $rules)
    {
        $this->coverage = $rules->isEmpty() ? new NoCoverage() : new Coverages()->of(rules: $rules);
    }

    public static function from(Rules $rules): RuleSet
    {
        return new RuleSet(rules: $rules);
    }

    public static function single(Rule $rule): RuleSet
    {
        return new RuleSet(rules: Rules::of($rule));
    }

    public function redact(array $payload): array
    {
        return PayloadWalk::keeping(visits: new Visits())->from(payload: $payload, coverage: $this->coverage);
    }
}
