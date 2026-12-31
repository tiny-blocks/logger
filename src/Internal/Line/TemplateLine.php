<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Internal\Line;

use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Internal\CorrelationColumn;
use TinyBlocks\Logger\Internal\EncodedPayload;
use TinyBlocks\Logger\Internal\EscapedField;
use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Time\Instant;
use TinyBlocks\Time\Timezone;
use ValueError;

final readonly class TemplateLine implements EntryLine
{
    private const array SAMPLE_COLUMNS = ['', '', '', '', '', ''];
    private const string DEFAULT_TEMPLATE = "%s component=%s correlation_id=%s level=%s key=%s data=%s\n";

    private function __construct(private string $template, private string $component)
    {
    }

    public static function from(string $template): TemplateLine
    {
        return new TemplateLine(template: $template === '' ? self::DEFAULT_TEMPLATE : $template, component: '');
    }

    public function format(string $key, LogLevel $level, array $payload, CorrelationColumn $correlation): string
    {
        return sprintf(
            $this->template,
            Instant::now()->toIso8601(zone: Timezone::local()),
            $this->component,
            EscapedField::fromWord(value: $correlation->toString())->toString(),
            $level->value,
            EscapedField::fromSentence(value: $key)->toString(),
            EncodedPayload::from(payload: $payload)->toString()
        );
    }

    public function withComponent(string $component): TemplateLine
    {
        try {
            vsprintf($this->template, self::SAMPLE_COLUMNS);
        } catch (ValueError $failure) {
            throw new MalformedTemplate(format: $this->template, previous: $failure);
        }

        return new TemplateLine(
            template: $this->template,
            component: EscapedField::fromWord(value: $component)->toString()
        );
    }
}
