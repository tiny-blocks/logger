<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

/**
 * What every strategy together does to one place of a payload.
 */
interface Coverage
{
    /**
     * Writes one level of the payload.
     *
     * @param PayloadWalk $walk The walk that reaches whatever is nested in the level.
     * @param int $depth The depth of the level, counted from one.
     * @param array<int|string, mixed> $payload The level to write.
     * @return array<int|string, mixed> The level as it is written.
     */
    public function over(PayloadWalk $walk, int $depth, array $payload): array;

    /**
     * Returns what is done to the field a key names.
     *
     * @param int|string $key The key of the field, as the payload spells it.
     * @return FieldPlan The effect on the field and the coverage of whatever is nested in it.
     */
    public function planOf(int|string $key): FieldPlan;
}
