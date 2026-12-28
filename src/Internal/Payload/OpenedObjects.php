<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Payload;

use TinyBlocks\Logger\Internal\Redactor\FieldPlan;

final readonly class OpenedObjects implements ObjectReading
{
    public function __construct(private Visits $visits)
    {
    }

    public function read(FieldPlan $plan, PayloadWalk $walk, int $depth, mixed $value): mixed
    {
        if (!is_object($value)) {
            return Marker::ofType(value: $value);
        }

        return $this->visits->visit(
            reading: function () use ($plan, $walk, $depth, $value): mixed {
                $view = ObjectView::of(object: $value);

                return $view->shape->shape(written: match (true) {
                    is_scalar($view->content) => $plan->rendered(value: $view->content),
                    is_array($view->content)  => $walk->branch(
                        key: 0,
                        depth: $depth,
                        level: $plan->within,
                        payload: [
                            $plan->contentOf(
                                every: $plan->within,
                                visits: $this->visits,
                                content: $view->content
                            )
                        ]
                    ),
                    default                   => $walk->opaque(plan: $plan, depth: $depth, value: $view->content)
                });
            },
            identity: spl_object_id($value)
        );
    }
}
