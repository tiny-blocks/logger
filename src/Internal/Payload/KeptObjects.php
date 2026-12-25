<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use TinyBlocks\Logger\Internal\Redactor\FieldPlan;

final readonly class KeptObjects implements ObjectReading
{
    public function read(FieldPlan $plan, PayloadWalk $walk, int $depth, mixed $value): mixed
    {
        return $value;
    }
}
