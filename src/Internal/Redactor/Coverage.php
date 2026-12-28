<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

/**
 * What every strategy together does to one place of a payload.
 */
interface Coverage extends Level
{
    /**
     * Returns what is done to the field a key names.
     *
     * @param int|string $key The key of the field, as the payload spells it.
     * @return FieldPlan The effect on the field and the coverage of whatever is nested in it.
     */
    public function planOf(int|string $key): FieldPlan;
}
