<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use TinyBlocks\Logger\Internal\Redactor\FieldPlan;

final readonly class ScopedObjects implements ObjectReading
{
    public function __construct(private Visits $visits)
    {
    }

    public function read(FieldPlan $plan, PayloadWalk $walk, int $depth, mixed $value): mixed
    {
        $level = $plan->opened;

        if (!is_object($value) || is_null($level)) {
            return $value;
        }

        return $this->visits->visit(
            reading: static function () use ($walk, $depth, $level, $value): mixed {
                $view = ObjectView::of(object: $value);

                return is_array($view->content)
                    ? $view->shape->shape(
                        written: $walk->branch(key: 0, depth: $depth, level: $level, payload: [$view->content])
                    )
                    : $value;
            },
            identity: spl_object_id($value)
        );
    }
}
