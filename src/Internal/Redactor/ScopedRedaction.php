<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;
use TinyBlocks\Logger\Internal\Payload\Visits;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class ScopedRedaction implements Redaction
{
    private function __construct(
        private Coverage $every,
        private FieldMatcher $scope,
        private Coverage $preceding,
        private Redaction $redaction
    ) {
    }

    public static function from(FieldMatcher $scope, Redaction $redaction): ScopedRedaction
    {
        return new ScopedRedaction(
            every: new NoCoverage(),
            scope: $scope,
            preceding: new NoCoverage(),
            redaction: $redaction
        );
    }

    public function rule(): ContentRule
    {
        return new ContentRule(scope: $this->scope, content: $this, redaction: $this->redaction);
    }

    public function after(Coverage $preceding): ScopedRedaction
    {
        return clone($this, ['preceding' => $preceding]);
    }

    public function among(Coverage $every): ScopedRedaction
    {
        return clone($this, ['every' => $every]);
    }

    public function redact(array $payload): array
    {
        return $this->visiting(visits: new Visits(), payload: $payload);
    }

    public function visiting(Visits $visits, array $payload): array
    {
        return PayloadWalk::scoping(visits: $visits)->from(
            payload: $payload,
            coverage: new ScopedCoverage(
                every: $this->every,
                scope: $this->scope,
                visits: $visits,
                preceding: $this->preceding,
                redaction: $this->redaction
            )
        );
    }

    public function following(ScopedRedaction ...$earlier): ScopedRedaction
    {
        $rules = Rules::of(...array_map(static fn(ScopedRedaction $redaction): Rule => $redaction->rule(), $earlier));

        return $this->after(preceding: RuleSet::from(rules: $rules)->coverage);
    }
}
