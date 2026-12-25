<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

/**
 * What one strategy does to the fields of a payload, seen from one place of that payload.
 *
 * <p>A rule has no state that changes. Descending into a field yields the rule that applies there, which is
 * the same instance for as long as nothing changed.</p>
 */
interface Rule
{
    /**
     * Tells whether the rule names the field.
     *
     * @param FieldName $field The field, in the shape every spelling of it shares.
     * @return bool True when one of the names or patterns of the rule matches the field.
     */
    public function mentions(FieldName $field): bool;

    /**
     * Returns what the rule does to the field.
     *
     * @param FieldName $field The field, in the shape every spelling of it shares.
     * @return Outcome The effect on the field and the rule that applies inside it.
     */
    public function outcomeOf(FieldName $field): Outcome;

    /**
     * Tells whether the rule can name a number.
     *
     * @return bool True when the position of an element can be one of the names of the rule.
     */
    public function coversNumbers(): bool;
}
