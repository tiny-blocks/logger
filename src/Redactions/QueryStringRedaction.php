<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Redactions;

use TinyBlocks\Logger\Internal\Redactor\ComposedRedaction;

/**
 * Drops the query string and the user information of every URL carried in a value, keeping the path intact.
 *
 * <p>A URL reaches the log as an ordinary string, so no field name covers what rides after the
 * question mark: an identifier, a token, a filter carrying a document. The same goes for the user and
 * the password written before the host. The path is what a reader needs to know which route was
 * called, and it survives.</p>
 */
final readonly class QueryStringRedaction implements ComposedRedaction
{
    private const string PATTERN = '~(?<=://|:\\\\/\\\\/)[^\s/?#"<>\\\\]*@|(?<=\?)\S+~';

    private const string REPLACEMENT = '';

    private ComposedRedaction $redactor;

    private function __construct()
    {
        $this->redactor = GenericRedaction::replacing(pattern: self::PATTERN, replacement: self::REPLACEMENT);
    }

    /**
     * Builds a QueryStringRedaction dropping what follows the question mark and what precedes the host.
     *
     * @return QueryStringRedaction The created instance.
     */
    public static function default(): QueryStringRedaction
    {
        return new QueryStringRedaction();
    }

    public function core(): Redaction
    {
        return $this->redactor->core();
    }

    public function redact(array $payload): array
    {
        return $this->redactor->redact(payload: $payload);
    }
}
