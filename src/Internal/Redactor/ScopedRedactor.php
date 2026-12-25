<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Redactor;

use TinyBlocks\Logger\Internal\Payload\ObjectView;
use TinyBlocks\Logger\Redactions\Redaction;

final readonly class ScopedRedactor implements Redaction
{
    public function __construct(private FieldMatcher $scope, private Redaction $redaction)
    {
    }

    public function redact(array $payload): array
    {
        $redacted = [];

        foreach ($payload as $key => $value) {
            $isScoped = $this->scope->matches(field: FieldName::from(key: $key));
            $content = match (true) {
                is_array($value)               => $this->redact(payload: $value),
                $isScoped && is_object($value) => ObjectView::of(object: $value)->content,
                default                        => $value
            };

            $redacted[$key] = $isScoped && is_array($content) ? $this->redaction->redact(payload: $content) : $content;
        }

        return $redacted;
    }
}
