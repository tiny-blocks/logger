<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use BackedEnum;
use Throwable;
use UnitEnum;

final readonly class ObjectView
{
    private const int MAXIMUM_HANDOVERS = 32;

    private function __construct(public ObjectShape $shape, public mixed $content)
    {
    }

    public static function of(object $object): ObjectView
    {
        try {
            $content = SerializedObject::from(content: $object, handovers: self::MAXIMUM_HANDOVERS)->content;

            return match (true) {
                $content instanceof Throwable  => new ObjectView(
                    shape: ObjectShape::PLAIN,
                    content: ThrowableSummary::from(throwable: $content)->toArray()
                ),
                $content instanceof BackedEnum => new ObjectView(shape: ObjectShape::PLAIN, content: $content->value),
                $content instanceof UnitEnum   => new ObjectView(
                    shape: ObjectShape::PLAIN,
                    content: Marker::ofEnum(case: $content)
                ),
                is_object($content)            => new ObjectView(
                    shape: ObjectShape::MAP,
                    content: VisibleProperties::from(object: $content)->toArray()
                ),
                default                        => new ObjectView(shape: ObjectShape::PLAIN, content: $content)
            };
        } catch (Throwable $failure) {
            return new ObjectView(
                shape: ObjectShape::PLAIN,
                content: Marker::ofFailure(object: $object, failure: $failure)
            );
        }
    }
}
