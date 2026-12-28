<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\Marker;
use TinyBlocks\Logger\Internal\Payload\ObjectView;
use TinyBlocks\Logger\Internal\Payload\Visits;

final readonly class FieldPlan
{
    private const string OPAQUE = '********';

    private function __construct(
        public Effect $effect,
        public ?Level $opened,
        public Coverage $within,
        private array $contents,
        private array $renderings
    ) {
    }

    public static function from(Coverage $within, Outcomes $outcomes): FieldPlan
    {
        return new FieldPlan(
            effect: $outcomes->strongest(),
            opened: $within,
            within: $within,
            contents: $outcomes->contents(),
            renderings: $outcomes->renderings()
        );
    }

    public static function closed(Coverage $within): FieldPlan
    {
        return new FieldPlan(effect: Effect::KEPT, opened: null, within: $within, contents: [], renderings: []);
    }

    public static function opened(Level $opened, Coverage $within): FieldPlan
    {
        return new FieldPlan(effect: Effect::KEPT, opened: $opened, within: $within, contents: [], renderings: []);
    }

    public static function untouched(Coverage $within): FieldPlan
    {
        return FieldPlan::opened(opened: $within, within: $within);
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

    public function contentOf(Coverage $every, Visits $visits, array $content): array
    {
        return array_reduce(
            $this->contents,
            static fn(array $carry, ScopedRedaction $redaction): array => $redaction
                ->among(every: $every)
                ->visiting(visits: $visits, payload: $carry),
            $content
        );
    }
}
