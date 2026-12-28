<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Redactions\Mask;

final readonly class VisibleWords implements VisibleShape
{
    private const string WORD = '/\S++/u';

    public function __construct(private VisibleEdges $edges)
    {
    }

    public function applyTo(Mask $mask, string $value): string
    {
        if (preg_match_all(self::WORD, $value, $words) === false) {
            preg_match_all(self::WORD, mb_scrub($value, 'UTF-8'), $words);
        }

        return implode(' ', array_map(
            fn(string $word): string => $this->edges->applyTo(mask: $mask, value: $word),
            $words[0]
        ));
    }
}
