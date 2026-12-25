<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\Marker;
use TinyBlocks\Logger\Internal\Payload\ObjectView;

final readonly class FieldPlan
{
    private const string OPAQUE = '********';

    private function __construct(public Effect $effect, public Coverage $within, private array $renderings)
    {
    }

    public static function from(Coverage $within, Outcomes $outcomes): FieldPlan
    {
        return new FieldPlan(
            effect: $outcomes->strongest(),
            within: $within,
            renderings: $outcomes->renderings()
        );
    }

    public static function untouched(Coverage $within): FieldPlan
    {
        return new FieldPlan(effect: Effect::KEPT, within: $within, renderings: []);
    }

    public function rendered(bool|float|int|string $value): bool|float|int|string
    {
        $rendered = is_float($value) ? Marker::unlessFinite(value: $value) : $value;

        foreach ($this->renderings as $rendering) {
            $rendered = $rendering($rendered);
        }

        return $rendered;
    }

    public function concealed(mixed $value): bool|float|int|string
    {
        $content = is_object($value) ? ObjectView::of(object: $value)->content : self::OPAQUE;

        return $this->rendered(value: is_scalar($content) ? $content : self::OPAQUE);
    }
}
