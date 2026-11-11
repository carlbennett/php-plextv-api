<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Internal;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \XMLReader;

/**
 * Decodes reply bodies safely. Bodies can hold tokens, so they never appear in exception messages, and the
 * parameters that receive them are hidden from stack traces.
 *
 * @internal
 */
final class Reply
{
    /** The deepest JSON nesting accepted. */
    public const int JSON_DEPTH = 64;

    private function __construct() {}

    /**
     * @param string $context Names the request in messages, such as "GET /api/v2/user".
     * @return array<mixed> The decoded JSON object or list.
     * @throws UnexpectedResponseException if the body is not a JSON object or list, or is nested too deeply.
     */
    public static function decodeJson(#[\SensitiveParameter] string $body, string $context): array
    {
        try
        {
            $value = \json_decode($body, true, self::JSON_DEPTH, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        }
        catch (\JsonException $e)
        {
            // the JsonException is not chained: its trace would carry the start of the body
            throw new UnexpectedResponseException(\sprintf('%s: malformed JSON response: %s', $context, $e->getMessage()));
        }

        if (!\is_array($value))
            throw new UnexpectedResponseException(\sprintf('%s: JSON response is not an object or list', $context));

        return $value;
    }

    /**
     * Reads an XML body node by node. Documents with a DOCTYPE are rejected, so no DTD, entity, or external resource
     * is ever processed, and libxml is never allowed to use the network.
     *
     * @param string $charset The charset from the Content-Type header, or an empty string.
     * @param string $context Names the request in messages, such as "GET /api/users".
     * @param \Closure(XMLReader): void $visit Called for every node, with the reader positioned on it.
     * @throws UnexpectedResponseException if the body is not well-formed XML or has a DOCTYPE.
     */
    public static function readXml(#[\SensitiveParameter] string $body, string $charset, string $context, #[\SensitiveParameter] \Closure $visit): void
    {
        // Only UTF-8 (and its subset US-ASCII) is accepted: Plex.tv sends UTF-8, and the byte-level checks below
        // would miss markup in a wider encoding such as UTF-16, whose bytes include NULs.
        if (!self::isUtf8Charset($charset))
            throw new UnexpectedResponseException(\sprintf('%s: XML response must be UTF-8', $context));

        if (\str_contains($body, "\0") || \str_starts_with($body, "\xFE\xFF") || \str_starts_with($body, "\xFF\xFE"))
            throw new UnexpectedResponseException(\sprintf('%s: XML response must be UTF-8', $context));

        if (\preg_match('/^(?:\xEF\xBB\xBF)?<\?xml[^>]*\bencoding\s*=\s*["\']([^"\']*)["\']/', $body, $match) === 1
            && !self::isUtf8Charset($match[1]))
            throw new UnexpectedResponseException(\sprintf('%s: XML response must be UTF-8', $context));

        // libxml reads ahead, so it can fail on an entity before the reader reports the DOCTYPE node; '<' cannot
        // appear unescaped in attribute values or text, so this only matches markup, comments, or CDATA
        if (\stripos($body, '<!DOCTYPE') !== false)
            throw new UnexpectedResponseException(\sprintf('%s: XML response must not have a DOCTYPE', $context));

        $xml = new XMLReader();
        $use_errors = \libxml_use_internal_errors(true);
        \libxml_clear_errors();

        try
        {
            try
            {
                $opened = $xml->XML($body, 'UTF-8', \LIBXML_NONET | \LIBXML_BIGLINES | \LIBXML_COMPACT);
            }
            catch (\ValueError)
            {
                $opened = false; // for example an empty body
            }

            if (!$opened)
                throw new UnexpectedResponseException(\sprintf('%s: cannot parse XML response', $context));

            while ($xml->read())
            {
                if ($xml->nodeType === XMLReader::DOC_TYPE)
                    throw new UnexpectedResponseException(\sprintf('%s: XML response must not have a DOCTYPE', $context));

                $visit($xml);
            }

            // libxml's message can quote the body, which may hold tokens, so only its position is reported
            $error = \libxml_get_last_error();
            if ($error !== false)
                throw new UnexpectedResponseException(\sprintf('%s: malformed XML response at line %d, column %d', $context, $error->line, $error->column));
        }
        finally
        {
            $xml->close();
            \libxml_clear_errors();
            \libxml_use_internal_errors($use_errors);
        }
    }

    /**
     * @param string $charset A charset from a Content-Type header or an XML declaration; empty when absent.
     */
    private static function isUtf8Charset(string $charset): bool
    {
        return \in_array(\strtolower(\trim($charset, " \t")), ['', 'utf-8', 'utf8', 'us-ascii'], true);
    }

    /**
     * Reads every attribute of the element the reader is positioned on, leaving the reader on that element.
     *
     * @return array<string, string>
     */
    public static function attributes(XMLReader $xml): array
    {
        $attributes = [];
        if ($xml->moveToFirstAttribute())
        {
            do
            {
                $attributes[$xml->name] = $xml->value;
            }
            while ($xml->moveToNextAttribute());

            $xml->moveToElement();
        }

        return $attributes;
    }

    /**
     * Narrows a decoded JSON value to an object.
     *
     * @return array<mixed>
     * @throws UnexpectedResponseException if the value is not a JSON object.
     */
    public static function object(#[\SensitiveParameter] mixed $value, string $what): array
    {
        if (!\is_array($value) || ($value !== [] && \array_is_list($value)))
            throw new UnexpectedResponseException(\sprintf('%s is not a JSON object', $what));

        return $value;
    }

    /**
     * Narrows a decoded JSON value to a list.
     *
     * @return list<mixed>
     * @throws UnexpectedResponseException if the value is not a JSON list.
     */
    public static function list(#[\SensitiveParameter] mixed $value, string $what): array
    {
        if (!\is_array($value) || !\array_is_list($value))
            throw new UnexpectedResponseException(\sprintf('%s is not a JSON list', $what));

        return $value;
    }
}
