<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class VisibleLocalPart implements VisibleShape
{
    public function __construct(private VisibleEdges $edges)
    {
    }

    public function applyTo(Mask $mask, string $value): string
    {
        $atPosition = mb_strrpos($value, '@', encoding: 'UTF-8');

        if ($atPosition === false) {
            return $mask->applyTo(hidden: $value);
        }

        $template = '%s%s';

        return sprintf(
            $template,
            $this->edges->applyTo(mask: $mask, value: mb_substr($value, 0, $atPosition, 'UTF-8')),
            mb_substr($value, $atPosition, null, 'UTF-8')
        );
    }
}
