<?php

declare(strict_types=1);

namespace TinyBlocks\Logger;

use TinyBlocks\Logger\Exceptions\MalformedTemplate;
use TinyBlocks\Logger\Exceptions\UnwritableStream;
use TinyBlocks\Logger\Internal\Line\EntryLine;
use TinyBlocks\Logger\Internal\Line\JsonLine;
use TinyBlocks\Logger\Internal\Line\TemplateLine;
use TinyBlocks\Logger\Redactions\Redaction;

/**
 * Fluent description of a StreamLogger: a stream, correlation, line format, component, minimum
 * level, and redactions.
 *
 * <p>Immutable, so every <code>with</code> returns a copy and the builder it came from still
 * describes what it described before.</p>
 */
final readonly class StreamLoggerBuilder
{
    private function __construct(
        public EntryLine $line,
        public mixed $stream,
        public string $template,
        public string $component,
        public array $redactions,
        public ?Correlation $correlation,
        public LogLevel $minimumLevel
    ) {
    }

    /**
     * Creates a StreamLoggerBuilder with the baseline description.
     *
     * @return StreamLoggerBuilder A builder writing to standard error, with no redaction and no threshold.
     */
    public static function default(): StreamLoggerBuilder
    {
        return new StreamLoggerBuilder(
            line: TemplateLine::from(template: ''),
            stream: null,
            template: '',
            component: '',
            redactions: [],
            correlation: null,
            minimumLevel: LogLevel::DEBUG
        );
    }

    /**
     * Builds a StreamLogger from what the builder describes.
     *
     * @return StreamLogger The configured logger instance.
     * @throws UnwritableStream If the stream is not an open and writable stream.
     * @throws MalformedTemplate If the format template can never be rendered.
     */
    public function build(): StreamLogger
    {
        return StreamLogger::from(builder: $this);
    }

    /**
     * Returns a copy of the builder with the stream replaced.
     *
     * <p>The stream is checked by {@see StreamLoggerBuilder::build()}. Null is the standard error.</p>
     *
     * @param mixed $stream The open and writable stream log entries are written to.
     * @return StreamLoggerBuilder A copy of the builder with the stream set.
     */
    public function withStream(mixed $stream): StreamLoggerBuilder
    {
        return clone($this, ['stream' => $stream]);
    }

    /**
     * Returns a copy of the builder with the format template replaced.
     *
     * <p>The template is checked by {@see StreamLoggerBuilder::build()}. An empty text is the default template.
     * The last of {@see withTemplate} and {@see withJsonLines} wins.</p>
     *
     * @param string $template The format template applied to every entry.
     * @return StreamLoggerBuilder A copy of the builder with the template set.
     */
    public function withTemplate(string $template): StreamLoggerBuilder
    {
        return clone($this, ['line' => TemplateLine::from(template: $template), 'template' => $template]);
    }

    /**
     * Returns a copy of the builder with the component replaced.
     *
     * @param string $component The component name identifying the log source.
     * @return StreamLoggerBuilder A copy of the builder with the component set.
     */
    public function withComponent(string $component): StreamLoggerBuilder
    {
        return clone($this, ['component' => $component]);
    }

    /**
     * Returns a copy of the builder that writes every entry as one JSON object.
     *
     * <p>The last of {@see withTemplate} and {@see withJsonLines} wins.</p>
     *
     * @return StreamLoggerBuilder A copy of the builder writing JSON lines.
     */
    public function withJsonLines(): StreamLoggerBuilder
    {
        return clone($this, ['line' => JsonLine::create()]);
    }

    /**
     * Returns a copy of the builder with the redactions added to the ones already described.
     *
     * @param Redaction ...$redactions The redaction strategies applied before writing.
     * @return StreamLoggerBuilder A copy of the builder carrying the previous and the new redactions.
     */
    public function withRedactions(Redaction ...$redactions): StreamLoggerBuilder
    {
        return clone($this, ['redactions' => [...$this->redactions, ...array_values($redactions)]]);
    }

    /**
     * Returns a copy of the builder with the correlation replaced.
     *
     * @param Correlation $correlation The correlation shared across log entries.
     * @return StreamLoggerBuilder A copy of the builder with the correlation set.
     */
    public function withCorrelation(Correlation $correlation): StreamLoggerBuilder
    {
        return clone($this, ['correlation' => $correlation]);
    }

    /**
     * Returns a copy of the builder with the minimum level replaced.
     *
     * @param LogLevel $minimumLevel The lowest severity that is written.
     * @return StreamLoggerBuilder A copy of the builder with the minimum level set.
     */
    public function withMinimumLevel(LogLevel $minimumLevel): StreamLoggerBuilder
    {
        return clone($this, ['minimumLevel' => $minimumLevel]);
    }
}
