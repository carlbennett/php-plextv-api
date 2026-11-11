<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Internal;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\HttpException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\TransportException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \XMLReader;

/**
 * Sends a request to Plex.tv with the X-Plex-* identity headers, and turns failures into typed exceptions.
 *
 * Requests always go to Config::$base_url (https://plex.tv) plus a fixed path template; no public method accepts a
 * full URL. Path parameters are percent-encoded, query strings are built with http_build_query(), and the token is
 * sent only in the X-Plex-Token header. Exception messages name the method and path template, never the full URL.
 *
 * @internal
 * @phpstan-import-type Reply from HttpRequest as HttpReply
 */
final class PlexRequest
{
    /** The origin of the Plex.tv API. */
    private const string ORIGIN = 'https://plex.tv';

    /** Hosts that Config::$base_url may point at instead of ORIGIN, for tests. */
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1'];

    private function __construct() {}

    /**
     * Sends a request and checks its status code.
     *
     * @param string $method The HTTP method, such as "GET".
     * @param string $path A path template relative to the origin, such as "/api/v2/home/users/{uuid}/switch".
     * @param ?string $token The user or server token, sent in the X-Plex-Token header; null for none.
     * @param array<string, scalar> $query Query string fields.
     * @param ?array<string, mixed> $form Form fields for the body, or null for no body.
     * @param string $formMimeType The Content-Type of the form; empty for application/x-www-form-urlencoded.
     * @param list<int> $okCodes The status codes that count as success.
     * @param array<string, string|int> $pathParams Values for the {placeholders} in $path; each is percent-encoded.
     * @param string $accept The Accept header.
     * @param bool $requireClientId Whether Config::$client_id must be set; always true when a token is sent.
     * @param bool $redactQuery Whether the query holds a secret: redirects are not followed and Reply['url'] is redacted.
     * @return HttpReply
     * @throws \InvalidArgumentException if the token or a path parameter is empty or unsafe, before anything is sent.
     * @throws PlexTvAPIException if Config is incomplete or invalid, before anything is sent.
     * @throws TransportException if the request did not complete.
     * @throws HttpException (or the subclass for the status code) if the status code is not in $okCodes.
     */
    public static function send(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token = null,
        #[\SensitiveParameter] array $query = [],
        #[\SensitiveParameter] ?array $form = null,
        string $formMimeType = '',
        array $okCodes = [200, 201, 204],
        array $pathParams = [],
        string $accept = 'application/json',
        bool $requireClientId = true,
        bool $redactQuery = false
    ): array
    {
        $url = self::url($path, $pathParams, $query);
        $headers = self::headers($token, $requireClientId, $accept);
        $reply = HttpRequest::execute($method, $url, $formMimeType, $form, $headers, $redactQuery);

        HttpRequest::expectStatus($reply, $okCodes, self::context($method, $path));
        return $reply;
    }

    /**
     * Sends a request and decodes its JSON reply. Parameters are as for send().
     *
     * @param array<string, scalar> $query
     * @param ?array<string, mixed> $form
     * @param list<int> $okCodes
     * @param array<string, string|int> $pathParams
     * @return array<mixed> The decoded JSON object or list.
     * @throws UnexpectedResponseException if the reply is not JSON.
     * @throws \InvalidArgumentException if the token or a path parameter is empty or unsafe, before anything is sent.
     * @throws PlexTvAPIException if Config is incomplete or invalid, before anything is sent.
     * @throws TransportException if the request did not complete.
     * @throws HttpException (or the subclass for the status code) if the status code is not in $okCodes.
     */
    public static function json(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token = null,
        #[\SensitiveParameter] array $query = [],
        #[\SensitiveParameter] ?array $form = null,
        array $okCodes = [200, 201],
        array $pathParams = [],
        bool $requireClientId = true,
        bool $redactQuery = false
    ): array
    {
        $reply = self::send($method, $path, $token, $query, $form, '', $okCodes, $pathParams, 'application/json', $requireClientId, $redactQuery);
        $context = self::context($method, $path);

        HttpRequest::expectReply($reply, 'application/json', $okCodes, $context);
        return Reply::decodeJson($reply['reply'], $context);
    }

    /**
     * Sends a request and reads its XML reply node by node. Parameters are as for send().
     *
     * @param array<string, scalar> $query
     * @param \Closure(XMLReader): void $visit Called for every node, see Reply::readXml().
     * @param array<string, string|int> $pathParams
     * @throws UnexpectedResponseException if the reply is not safe, well-formed XML.
     * @throws \InvalidArgumentException if the token or a path parameter is empty or unsafe, before anything is sent.
     * @throws PlexTvAPIException if Config is incomplete or invalid, before anything is sent.
     * @throws TransportException if the request did not complete.
     * @throws HttpException (or the subclass for the status code) if the status code is not in $okCodes.
     */
    public static function xml(
        string $method,
        string $path,
        #[\SensitiveParameter] ?string $token,
        #[\SensitiveParameter] array $query,
        #[\SensitiveParameter] \Closure $visit,
        array $pathParams = []
    ): void
    {
        $reply = self::send($method, $path, $token, $query, null, '', [200], $pathParams, 'application/xml');
        $context = self::context($method, $path);

        $charset = HttpRequest::expectReply($reply, 'application/xml', [200], $context);
        Reply::readXml($reply['reply'], $charset, $context, $visit);
    }

    /**
     * Builds the X-Plex-* headers sent with every request.
     *
     * @param ?string $token The token for the X-Plex-Token header, or null for none.
     * @param bool $requireClientId Whether Config::$client_id must be set; always true when a token is sent.
     * @param string $accept The Accept header.
     * @return list<string> Headers as "Name: value" strings.
     * @throws \InvalidArgumentException if the token is empty.
     * @throws PlexTvAPIException if a client identifier is required but not set.
     */
    public static function headers(#[\SensitiveParameter] ?string $token, bool $requireClientId, string $accept = 'application/json'): array
    {
        if ($token === '')
            throw new \InvalidArgumentException('the token must not be empty');

        $client_id = ($token !== null || $requireClientId) ? Config::requireClientId() : Config::$client_id;

        $headers = [
            'Accept: ' . $accept,
            'X-Plex-Product: ' . Config::$product,
            'X-Plex-Version: ' . Config::$version,
            'X-Plex-Platform: ' . Config::$platform,
            'X-Plex-Platform-Version: ' . \PHP_VERSION,
            'X-Plex-Device-Name: ' . (Config::$device_name ?? Config::$product),
        ];

        if ($client_id !== null && $client_id !== '')
            $headers[] = 'X-Plex-Client-Identifier: ' . $client_id;

        if ($token !== null)
            $headers[] = 'X-Plex-Token: ' . $token;

        return $headers;
    }

    /**
     * Builds the request URL from the origin, a path template, and query fields.
     *
     * @param array<string, string|int> $pathParams
     * @param array<string, scalar> $query
     * @throws \InvalidArgumentException if the path or a path parameter is unsafe.
     * @throws PlexTvAPIException if Config::$base_url is not allowed.
     */
    public static function url(string $path, array $pathParams = [], #[\SensitiveParameter] array $query = []): string
    {
        if (!\str_starts_with($path, '/') || \str_starts_with($path, '//') || \preg_match('/[?#\\\\\s]|\/\.\.?(\/|$)/', $path) === 1)
            throw new \InvalidArgumentException('the path must be an absolute path without a query, fragment, or dot segments');

        $replacements = [];
        foreach ($pathParams as $name => $value)
        {
            $value = (string) $value;
            if ($value === '' || $value === '.' || $value === '..')
                throw new \InvalidArgumentException(\sprintf('the %s path parameter must not be empty or a dot segment', $name));

            $replacements['{' . $name . '}'] = \rawurlencode($value);
        }

        $path = \strtr($path, $replacements);
        if (\str_contains($path, '{') || \str_contains($path, '}'))
            throw new \InvalidArgumentException('the path has a placeholder without a value');

        $url = self::origin() . $path;
        if ($query !== [])
            $url .= '?' . \http_build_query($query, '', '&', \PHP_QUERY_RFC3986);

        return $url;
    }

    /**
     * @return string Config::$base_url without a trailing slash.
     * @throws PlexTvAPIException if it is neither the Plex.tv origin nor a loopback address.
     */
    private static function origin(): string
    {
        $base = \rtrim(Config::$base_url, '/');
        if ($base === self::ORIGIN) return $base;

        $parts = \parse_url($base);
        $scheme = \strtolower($parts['scheme'] ?? '');
        $host = \strtolower(\trim($parts['host'] ?? '', '[]'));

        if ($parts === false || !\in_array($scheme, ['http', 'https'], true) || !\in_array($host, self::LOOPBACK_HOSTS, true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment']))
            throw new PlexTvAPIException(\sprintf('Config::$base_url must be %s, or a loopback address for tests', self::ORIGIN));

        return $base;
    }

    /**
     * @return string The method and path template, for exception messages.
     */
    private static function context(string $method, string $path): string
    {
        return \sprintf('%s %s', $method, $path);
    }
}
