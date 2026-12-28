<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use TinyBlocks\Logger\Redactions\Redaction;

final readonly class CardRedaction implements Redaction
{
    public function redact(array $context): array
    {
        return isset($context['card']) ? [...$context, 'card' => '[card]'] : $context;
    }
}
