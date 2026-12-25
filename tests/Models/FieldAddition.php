<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Models;

use TinyBlocks\Logger\Redactions\Redaction;

final readonly class FieldAddition implements Redaction
{
    public function __construct(private string $name, private mixed $value)
    {
    }

    public function redact(array $payload): array
    {
        return [...$payload, $this->name => $this->value];
    }
}
