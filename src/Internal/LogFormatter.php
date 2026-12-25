<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use TinyBlocks\Logger\LogLevel;

final readonly class LogFormatter
{
    private const string DEFAULT_TEMPLATE = "%s component=%s correlation_id=%s level=%s key=%s data=%s\n";

    private function __construct(private string $template, private string $component)
    {
    }

    public static function fromTemplate(string $template, string $component): LogFormatter
    {
        return new LogFormatter(
            template: $template,
            component: EscapedField::from(value: $component)->toString()
        );
    }

    public static function fromComponent(string $component): LogFormatter
    {
        return LogFormatter::fromTemplate(template: self::DEFAULT_TEMPLATE, component: $component);
    }

    public function format(string $key, LogLevel $level, array $payload, CorrelationColumn $correlation): string
    {
        return sprintf(
            $this->template,
            new DateTimeImmutable()->format(DateTimeInterface::ATOM),
            $this->component,
            EscapedField::from(value: $correlation->toString())->toString(),
            $level->value,
            EscapedField::from(value: $key)->toString(),
            EncodedPayload::from(payload: $payload)->toString()
        );
    }
}
