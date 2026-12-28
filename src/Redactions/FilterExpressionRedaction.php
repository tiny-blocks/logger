<?php

declare(strict_types=1);

namespace TinyBlocks\Logger\Redactions;

use TinyBlocks\Logger\Internal\Redactor\ComposedRedaction;

/**
 * Masks the operand of every comparison in a filter expression, keeping field and operator visible.
 *
 * <p>A filter arrives as one string, so the field names inside it are out of reach of any field
 * based strategy, and the operand is where the sensitive value sits. Written for the comparison
 * syntax RSQL and FIQL share, where <code>status==active</code> and <code>document=in=(...)</code>
 * are the shapes a query takes, including the parenthesized list of an <code>=in=</code> comparison
 * and an operand in quotes, whatever it carries. What is asked stays readable, what is asked about
 * does not.</p>
 *
 * <p>The short operators, such as <code>&gt;=</code>, also appear in stack traces and in markup, so they
 * are covered only where the whole value starts with a comparison, and in the ones that follow it.</p>
 */
final readonly class FilterExpressionRedaction implements ComposedRedaction
{
    private const string PATTERN = '/((?<![^;,()=!<>\s])[^;,()=!<>\s]++'
        . '(?:==|!=|=[a-z]{1,32}=(?!=)(?:(?:in|out|like|[lg][te])=)?+)'
        . '|(?:\A\(*+|\G\)*+(?:[;,]|\s++(?:and|or)\s++)\(*+)[\w.\-]++(?<=\w)[<>]=?+'
        . '(?=(?:(?&quoted)|[^;,()<>=\s]++)(?:[;,)]|\s++(?:and|or)\s|\z)))'
        . '(?:(?<=[a-z]=)(?:[a-z]*+=)*+)?+'
        . '(?:\((?:\s*+(?&quoted)?+[^,)]*+,)*+\s*+(?&quoted)?+[^,)]*+\)?+|(?&quoted)?+[^;,()\s]*+)'
        . '(?(DEFINE)(?<quoted>"(?:[^"\\\\]++|\\\\.?)*+(?:"|\z)|\'(?:[^\'\\\\]++|\\\\.?)*+(?:\'|\z)))/is';

    private const string REPLACEMENT = '${1}********';

    private ComposedRedaction $redactor;

    private function __construct()
    {
        $this->redactor = GenericRedaction::replacing(pattern: self::PATTERN, replacement: self::REPLACEMENT);
    }

    /**
     * Builds a FilterExpressionRedaction masking the operand of every comparison it finds.
     *
     * @return FilterExpressionRedaction The created instance.
     */
    public static function default(): FilterExpressionRedaction
    {
        return new FilterExpressionRedaction();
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
