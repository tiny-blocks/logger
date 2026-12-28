<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\PayloadWalk;

/**
 * What writes one level of a payload.
 */
interface Level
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
}
