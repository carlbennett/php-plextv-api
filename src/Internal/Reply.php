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
    public static function readXml(#[\SensitiveParameter] string $body, string $charset, string $context, \Closure $visit): void
    {
        // libxml reads ahead, so it can fail on an entity before the reader reports the DOCTYPE node; '<' cannot
        // appear unescaped in attribute values or text, so this only matches markup, comments, or CDATA
        if (\stripos($body, '<!DOCTYPE') !== false)
            throw new UnexpectedResponseException(\sprintf('%s: XML response must not have a DOCTYPE', $context));

        $xml = new XMLReader();
        $use_errors = \libxml_use_internal_errors(true);
        \libxml_clear_errors();

        try
        {
            // an empty encoding is invalid; null lets libxml use the XML declaration or its default
            if (!$xml->XML($body, $charset !== '' ? $charset : null, \LIBXML_NONET | \LIBXML_BIGLINES | \LIBXML_COMPACT))
                throw new UnexpectedResponseException(\sprintf('%s: cannot parse XML response', $context));

            while ($xml->read())
            {
                if ($xml->nodeType === XMLReader::DOC_TYPE)
                    throw new UnexpectedResponseException(\sprintf('%s: XML response must not have a DOCTYPE', $context));

                $visit($xml);
            }

            $error = \libxml_get_last_error();
            if ($error !== false)
                throw new UnexpectedResponseException(\sprintf('%s: malformed XML response: %s', $context, HttpRequest::printable(\trim($error->message))));
        }
        finally
        {
            $xml->close();
            \libxml_clear_errors();
            \libxml_use_internal_errors($use_errors);
        }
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
    public static function object(mixed $value, string $what): array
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
    public static function list(mixed $value, string $what): array
    {
        if (!\is_array($value) || !\array_is_list($value))
            throw new UnexpectedResponseException(\sprintf('%s is not a JSON list', $what));

        return $value;
    }
}
