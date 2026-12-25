<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

final class Coverages
{
    private const int CAPACITY = 256;

    private array $known = [];

    public function of(Rules $rules): RuledCoverage
    {
        $identity = $rules->identity();

        if (isset($this->known[$identity])) {
            return $this->known[$identity];
        }

        if (count($this->known) >= self::CAPACITY) {
            array_walk($this->known, static fn(RuledCoverage $coverage) => $coverage->forget());
            $this->known = [];
        }

        $this->known[$identity] = new RuledCoverage(rules: $rules, coverages: $this);

        return $this->known[$identity];
    }
}
