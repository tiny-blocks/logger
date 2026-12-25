<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use TinyBlocks\Logger\Redactions\Redaction;

final readonly class CredentialsRedaction implements Redaction
{
    public function redact(array $payload): array
    {
        return array_map(
            static fn(mixed $value): mixed => $value instanceof Credentials ? '[credentials]' : $value,
            $payload
        );
    }
}
