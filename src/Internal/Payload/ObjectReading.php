<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use TinyBlocks\Logger\Internal\Redactor\FieldPlan;

/**
 * What a walk does with a value that is neither text, number, nor array.
 */
interface ObjectReading
{
    /**
     * Returns what is written in the place of the value.
     *
     * @param FieldPlan $plan The plan of the field holding the value.
     * @param PayloadWalk $walk The walk that found the value.
     * @param int $depth The depth of the payload holding the field.
     * @param mixed $value The object or resource found.
     * @return mixed The value that takes its place.
     */
    public function read(FieldPlan $plan, PayloadWalk $walk, int $depth, mixed $value): mixed;
}
