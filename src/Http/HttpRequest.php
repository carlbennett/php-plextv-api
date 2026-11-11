<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Http;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\HttpException;
use \CarlBennett\PlexTvAPI\Exceptions\TransportException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;

/**
 * A small curl wrapper with safe defaults for talking to Plex.tv.
 *
 * Every request is limited to the protocols in HttpRequest::$protocols (https only by default), verifies TLS
 * certificates and host names, times out, and refuses response bodies larger than HttpRequest::$max_response_bytes.
 * Requests that carry a credential header (X-Plex-Token, Authorization, Cookie) never follow redirects, so the
 * credential cannot be forwarded to another host; their 3xx replies are returned as they are.
 *
 * @phpstan-type Reply array{sent_headers: list<string>, reply: string|false, error: string, error_code: int, url: string, reply_http_code: int, reply_mime_type: ?string, retry_after: ?int}
 * @phpstan-type SuccessReply array{sent_headers: list<string>, reply: non-empty-string, error: string, error_code: int, url: string, reply_http_code: int, reply_mime_type: string, retry_after: ?int}
 */
final class HttpRequest
{
    public const METHOD_DELETE = 'DELETE';
    public const METHOD_GET = 'GET';
    public const METHOD_HEAD = 'HEAD';
    public const METHOD_OPTIONS = 'OPTIONS';
    public const METHOD_POST = 'POST';
    public const METHOD_PUT = 'PUT';
    public const METHOD_UPLOAD = 'UPLOAD';

    /** The value that replaces credentials in Reply['sent_headers']. */
    public const REDACTED = '[redacted]';

    /** The error reported when a reply body exceeds HttpRequest::$max_response_bytes. */
    public const ERROR_TOO_LARGE = 'response body exceeds HttpRequest::$max_response_bytes';

    /** Header names, in lower case, whose values are credentials. */
    private const SENSITIVE_HEADERS = ['authorization', 'cookie', 'proxy-authorization', 'x-plex-token'];

    /** Protocols that HttpRequest::$protocols may list. */
    private const ALLOWED_PROTOCOLS = ['http', 'https'];

    /** Path to a CA bundle (CURLOPT_CAINFO) used to verify TLS certificates, or null for curl's default. */
    public static ?string $ca_bundle = null;
    /** Seconds allowed for connecting; must be greater than zero. */
    public static int $connect_timeout = 3;
    /** The largest reply body accepted, in bytes; must be greater than zero. */
    public static int $max_response_bytes = 8 * 1024 * 1024;
    /** Redirects followed by requests without credentials; zero or more. */
    public static int $max_redirects = 10;
    /**
     * Comma-separated protocols that requests and their redirects may use, from "http" and "https". Only widen this
     * to "http,https" to talk to a local test server; Plex.tv is https only.
     *
     * @var non-empty-string
     */
    public static string $protocols = 'https';
    /** Seconds allowed for the whole transfer, including connecting and redirects; must be greater than zero. */
    public static int $timeout = 30;
    public static string $user_agent = 'php-plextv-api/' . Config::VERSION . ' (+https://github.com/carlbennett/php-plextv-api)';

    /**
     * Replaces the curl transport when set. It receives the same arguments as execute() and must return the same
     * array shape. Intended for tests; leave null in production.
     *
     * It receives the request before any of the transport's protections (protocol limits, TLS verification, redirect
     * policy, size limit) apply, so any code that sets it sees tokens in the clear: never set it outside tests.
     *
     * @internal
     * @var (\Closure(string, string, string, ?array<string, mixed>, list<string>, bool): Reply)|null
     */
    public static ?\Closure $handler = null;

    private function __construct()
    {
        throw new \LogicException('static class cannot be instantiated');
    }

    /**
     * Executes an HTTP request and returns the reply from the server. Uses Curl.
     *
     * Initial headers include "Accept" and "User-Agent"; an extra header with the same name replaces an initial one.
     * The User-agent can be customized by changing HttpRequest::$user_agent.
     *
     * @param string $method The HTTP request method (e.g. HttpRequest::METHOD_GET).
     * @param string $url The URL to request, using one of the protocols in HttpRequest::$protocols.
     * @param string $form_mime_type The MIME-type of the $form parameter, sent in the "Content-Type" HTTP request header.
     * @param ?array<string, mixed> $form The key-value pairs of form fields as an array, can be empty or null to disable form.
     * @param list<string> $extra_headers Extra HTTP headers as "Name: value" strings, appended to the initial headers.
     * @param bool $redact_query Whether the URL's query string holds a secret, such as a PIN code. If so, redirects
     *     are not followed (as for a request with a credential header), and the query is redacted in Reply['url'].
     * @return Reply An array containing the HTTP reply information. Credentials in 'sent_headers' are redacted.
     * @throws \InvalidArgumentException if the method or URL is empty, the URL's protocol is not allowed, a header
     *     value contains CR, LF, or NUL characters, or a setting such as HttpRequest::$timeout is out of range.
     */
    public static function execute(
        string $method,
        #[\SensitiveParameter] string $url,
        string $form_mime_type = '',
        #[\SensitiveParameter] ?array $form = null,
        #[\SensitiveParameter] array $extra_headers = [],
        bool $redact_query = false
    ): array
    {
        if ($method === '' || $url === '')
            throw new \InvalidArgumentException('HTTP method and URL must not be empty');

        $protocols = self::protocols();
        self::checkSettings();

        $scheme = \parse_url($url, \PHP_URL_SCHEME);
        if (!\is_string($scheme) || !\in_array(\strtolower($scheme), $protocols, true))
            throw new \InvalidArgumentException('URL protocol is not allowed, see HttpRequest::$protocols');

        foreach (\array_merge([$form_mime_type, self::$user_agent], $extra_headers) as $value)
        {
            if (\strpbrk($value, "\r\n\0") !== false)
                throw new \InvalidArgumentException('HTTP header values must not contain CR, LF, or NUL characters');
        }

        // encode the body up front, so a body that cannot be encoded fails the same way with any transport
        $multipart = \stripos($form_mime_type, 'multipart/form-data') === 0;
        $body = $form && !$multipart ? self::encodeForm($form_mime_type, $form) : '';

        if (self::$handler !== null)
        {
            $reply = (self::$handler)($method, $url, $form_mime_type, $form, $extra_headers, $redact_query);
            $reply['sent_headers'] = self::redactHeaders($reply['sent_headers']);
            if ($redact_query) $reply['url'] = self::redactQuery($reply['url']);
            return $reply;
        }

        $credentials = self::hasCredentials($extra_headers);
        $curl = \curl_init();

        \curl_setopt($curl, \CURLOPT_PROTOCOLS_STR, \implode(',', $protocols));
        \curl_setopt($curl, \CURLOPT_REDIR_PROTOCOLS_STR, \implode(',', $protocols));
        \curl_setopt($curl, \CURLOPT_SSL_VERIFYPEER, true);
        \curl_setopt($curl, \CURLOPT_SSL_VERIFYHOST, 2);
        $ca_bundle = self::$ca_bundle;
        if ($ca_bundle !== null && $ca_bundle !== '')
            \curl_setopt($curl, \CURLOPT_CAINFO, $ca_bundle);

        \curl_setopt($curl, \CURLOPT_CONNECTTIMEOUT, self::$connect_timeout);
        \curl_setopt($curl, \CURLOPT_TIMEOUT, self::$timeout);
        // curl re-sends custom headers such as X-Plex-Token to every redirect target, whatever its host
        \curl_setopt($curl, \CURLOPT_FOLLOWLOCATION, !$credentials && !$redact_query);
        \curl_setopt($curl, \CURLOPT_MAXREDIRS, self::$max_redirects);
        \curl_setopt($curl, \CURLOPT_URL, $url);

        if ($method === self::METHOD_HEAD)
            \curl_setopt($curl, \CURLOPT_NOBODY, true);
        else
            \curl_setopt($curl, \CURLOPT_CUSTOMREQUEST, $method);

        $init_headers = [
            'Accept: application/json,text/json;q=0.5,application/xml,application/xhtml+xml,text/xml;q=0.4,text/html,text/plain,*/*;q=0.1',
            'Cache-Control: no-cache',
            'Connection: close',
            'Pragma: no-cache',
            \sprintf('User-Agent: %s', self::$user_agent),
        ];
        $headers = self::mergeHeaders($init_headers, $extra_headers);

        if ($form)
        {
            \curl_setopt($curl, \CURLOPT_POST, true);

            if (\defined('\CURLOPT_SAFE_UPLOAD'))
            {
                // disable processing of @ symbol as a filename in CURLOPT_POSTFIELDS.
                \curl_setopt($curl, \CURLOPT_SAFE_UPLOAD, true);
            }

            $form_mime_type = empty($form_mime_type) ? 'application/x-www-form-urlencoded' : $form_mime_type;

            if (\stripos($form_mime_type, 'multipart/form-data') === 0)
            {
                // curl encodes an array as multipart and sets the Content-Type header with its boundary itself.
                \curl_setopt($curl, \CURLOPT_POSTFIELDS, $form);
            }
            else
            {
                \curl_setopt($curl, \CURLOPT_POSTFIELDS, $body);
                $headers[] = 'Content-Type: ' . $form_mime_type;
            }
        }

        \curl_setopt($curl, \CURLOPT_HTTPHEADER, $headers);

        // Collect the body ourselves, so a reply without a Content-Length cannot exceed the limit either.
        $max_bytes = self::$max_response_bytes;
        $body = '';
        $too_large = false;
        \curl_setopt($curl, \CURLOPT_MAXFILESIZE_LARGE, $max_bytes);
        \curl_setopt($curl, \CURLOPT_WRITEFUNCTION, function ($curl, string $chunk) use (&$body, &$too_large, $max_bytes): int {
            $length = \strlen($chunk);
            if (\strlen($body) + $length > $max_bytes)
            {
                $too_large = true;
                return 0; // a short count makes curl abort the transfer
            }

            $body .= $chunk;
            return $length;
        });

        $retry_after = null;
        \curl_setopt($curl, \CURLOPT_HEADERFUNCTION, function ($curl, string $line) use (&$retry_after): int {
            if (\str_starts_with($line, 'HTTP/'))
                $retry_after = null; // the status line of another reply, after a redirect
            else if (\stripos($line, 'Retry-After:') === 0)
                $retry_after = self::parseRetryAfter(\substr($line, \strlen('Retry-After:')));

            return \strlen($line);
        });

        $ok = \curl_exec($curl);
        $error_code = \curl_errno($curl);
        if ($too_large || $error_code === \CURLE_FILESIZE_EXCEEDED)
        {
            $ok = false;
            $error_code = \CURLE_FILESIZE_EXCEEDED;
            $body = '';
        }

        $return = [];
        $return['sent_headers'] = self::redactHeaders($headers);
        $return['reply'] = $ok === true ? $body : false;
        $return['error'] = $return['reply'] !== false ? '' : ($error_code === \CURLE_FILESIZE_EXCEEDED ? self::ERROR_TOO_LARGE : \curl_error($curl));
        $return['error_code'] = $return['reply'] !== false ? 0 : $error_code;
        $effective_url = (string) \curl_getinfo($curl, \CURLINFO_EFFECTIVE_URL);
        $return['url'] = $redact_query ? self::redactQuery($effective_url) : $effective_url;
        $return['reply_http_code'] = \curl_getinfo($curl, \CURLINFO_RESPONSE_CODE);
        $mime_type = \curl_getinfo($curl, \CURLINFO_CONTENT_TYPE); // false, not null, when the transfer failed
        $return['reply_mime_type'] = \is_string($mime_type) ? $mime_type : null;
        $return['retry_after'] = $retry_after;

        return $return;
    }

    /**
     * Encodes a form body for its Content-Type: JSON for application/json (and +json types), otherwise
     * application/x-www-form-urlencoded. Multipart bodies are encoded by curl and are not handled here.
     *
     * In a urlencoded body, a list of scalars is sent as repeated "name[]=value" fields, and an empty list as a single
     * empty "name[]=" field, so that a list can be cleared. Other values are encoded by http_build_query().
     *
     * @param array<string, mixed> $form
     * @throws \InvalidArgumentException if a JSON body cannot be encoded, for example because a value is not UTF-8.
     */
    public static function encodeForm(string $form_mime_type, #[\SensitiveParameter] array $form): string
    {
        $type = \strtolower(\trim(\explode(';', $form_mime_type)[0]));
        if ($type === 'application/json' || \str_ends_with($type, '+json'))
        {
            try
            {
                return \json_encode($form, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
            }
            catch (\JsonException $e)
            {
                // the JsonException is not chained: its trace would carry the form
                throw new \InvalidArgumentException(\sprintf('the request body cannot be encoded as JSON: %s', $e->getMessage()));
            }
        }

        $fields = [];
        foreach ($form as $name => $value)
        {
            $is_scalar_list = \is_array($value) && \array_is_list($value)
                && \array_filter($value, fn (mixed $item): bool => !\is_scalar($item)) === [];

            if (!$is_scalar_list)
            {
                $fields[] = \http_build_query([$name => $value], '', '&');
                continue;
            }

            $field = \urlencode($name . '[]') . '=';
            if ($value === []) $fields[] = $field;
            foreach ($value as $item)
                $fields[] = $field . \urlencode(\is_bool($item) ? (string) (int) $item : (string) $item);
        }

        return \implode('&', \array_filter($fields, fn (string $field): bool => $field !== ''));
    }

    /**
     * Parses a Retry-After header value: either seconds, or an HTTP date.
     *
     * @return ?int The seconds to wait, zero or more, or null if the value is not understood.
     */
    public static function parseRetryAfter(#[\SensitiveParameter] string $value): ?int
    {
        $value = \trim($value);
        if (\preg_match('/^\d{1,9}$/', $value) === 1) return (int) $value;
        if (\preg_match('/^\d+$/', $value) === 1) return 999999999;

        $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $value, new \DateTimeZone('UTC'));
        return $date === false ? null : \max(0, $date->getTimestamp() - \time());
    }

    /**
     * Replaces the query string of a URL with HttpRequest::REDACTED.
     */
    public static function redactQuery(#[\SensitiveParameter] string $url): string
    {
        $query_at = \strpos($url, '?');
        return $query_at === false ? $url : \substr($url, 0, $query_at) . '?' . self::REDACTED;
    }

    /**
     * Replaces the values of credential headers, such as X-Plex-Token, with HttpRequest::REDACTED.
     *
     * @param list<string> $headers Headers as "Name: value" strings.
     * @return list<string>
     */
    public static function redactHeaders(#[\SensitiveParameter] array $headers): array
    {
        return \array_map(
            fn (string $header): string => self::isCredential($header) ? \strstr($header, ':', true) . ': ' . self::REDACTED : $header,
            $headers
        );
    }

    /**
     * @param list<string> $headers
     */
    private static function hasCredentials(#[\SensitiveParameter] array $headers): bool
    {
        foreach ($headers as $header)
        {
            if (self::isCredential($header)) return true;
        }

        return false;
    }

    private static function isCredential(#[\SensitiveParameter] string $header): bool
    {
        $name = \strstr($header, ':', true);
        return $name !== false && \in_array(\strtolower(\trim($name)), self::SENSITIVE_HEADERS, true);
    }

    /**
     * @param list<string> $init_headers
     * @param list<string> $extra_headers
     * @return list<string> The initial headers that no extra header replaces, followed by the extra headers.
     */
    private static function mergeHeaders(array $init_headers, #[\SensitiveParameter] array $extra_headers): array
    {
        $names = [];
        foreach ($extra_headers as $header)
            $names[\strtolower(\trim((string) \strstr($header, ':', true)))] = true;

        $kept = \array_filter($init_headers, fn (string $header): bool => !isset($names[\strtolower((string) \strstr($header, ':', true))]));
        return \array_merge(\array_values($kept), $extra_headers);
    }

    /**
     * @return non-empty-list<string> The protocols in HttpRequest::$protocols, in lower case.
     * @throws \InvalidArgumentException if it lists a protocol other than http or https.
     */
    private static function protocols(): array
    {
        $protocols = [];
        foreach (\explode(',', self::$protocols) as $protocol)
        {
            $protocol = \strtolower(\trim($protocol));
            if (!\in_array($protocol, self::ALLOWED_PROTOCOLS, true))
                throw new \InvalidArgumentException('HttpRequest::$protocols may only list http and https');

            $protocols[] = $protocol;
        }

        return $protocols;
    }

    /**
     * @throws \InvalidArgumentException if a timeout or limit is out of range; curl treats a zero timeout as none.
     */
    private static function checkSettings(): void
    {
        if (self::$connect_timeout <= 0)
            throw new \InvalidArgumentException('HttpRequest::$connect_timeout must be greater than zero');
        if (self::$timeout <= 0)
            throw new \InvalidArgumentException('HttpRequest::$timeout must be greater than zero');
        if (self::$max_redirects < 0)
            throw new \InvalidArgumentException('HttpRequest::$max_redirects must not be negative');
        if (self::$max_response_bytes <= 0)
            throw new \InvalidArgumentException('HttpRequest::$max_response_bytes must be greater than zero');
    }

    /**
     * Checks that a reply from execute() completed with one of the expected HTTP status codes.
     *
     * @param Reply $reply The array returned by execute().
     * @param list<int> $http_codes The HTTP response codes that count as success.
     * @param string $context Names the request in messages, such as "GET /api/v2/user"; never include secrets.
     * @throws TransportException if the request did not complete.
     * @throws HttpException (or the subclass for the status code) if the status code is not expected.
     */
    public static function expectStatus(#[\SensitiveParameter] array $reply, array $http_codes = [200], string $context = ''): void
    {
        $prefix = $context !== '' ? $context . ': ' : '';

        if ($reply['reply'] === false)
        {
            // curl_error() text can echo the URL, so report the generic description of the error code instead
            throw new TransportException(\sprintf('%sHTTP request failed: %s', $prefix, $reply['error_code'] > 0 ? \curl_strerror($reply['error_code']) : 'unknown error'));
        }

        if (!\in_array($reply['reply_http_code'], $http_codes, true))
        {
            throw HttpException::fromStatus(
                $reply['reply_http_code'],
                $reply['retry_after'],
                \sprintf('%sunexpected HTTP response code: %d', $prefix, $reply['reply_http_code'])
            );
        }
    }

    /**
     * Checks that a reply from execute() succeeded with a non-empty body of the expected MIME-type.
     *
     * @param Reply $reply The array returned by execute().
     * @param string $mime_type The expected MIME-type, such as "application/json".
     * @param list<int> $http_codes The HTTP response codes that count as success.
     * @param string $context Names the request in messages, such as "GET /api/v2/user"; never include secrets.
     * @return string The charset given in the Content-Type header, or an empty string if none.
     * @throws TransportException if the request did not complete.
     * @throws HttpException (or the subclass for the status code) if the status code is not expected.
     * @throws UnexpectedResponseException if the body is empty or not of the expected MIME-type.
     * @phpstan-assert SuccessReply $reply
     */
    public static function expectReply(#[\SensitiveParameter] array $reply, string $mime_type, array $http_codes = [200], string $context = ''): string
    {
        self::expectStatus($reply, $http_codes, $context);
        $prefix = $context !== '' ? $context . ': ' : '';

        if ($reply['reply'] === false || $reply['reply'] === '')
            throw new UnexpectedResponseException($prefix . 'empty HTTP response');

        $params = \explode(';', (string) $reply['reply_mime_type']);
        $reply_mime_type = \strtolower(\trim(\array_shift($params)));
        if ($reply_mime_type === '')
            throw new UnexpectedResponseException($prefix . 'HTTP response has no Content-Type');

        if ($reply_mime_type !== \strtolower($mime_type))
            throw new UnexpectedResponseException(\sprintf('%sunexpected MIME-type returned: %s', $prefix, self::printable($reply_mime_type)));

        foreach ($params as $param)
        {
            [$key, $value] = \array_pad(\explode('=', $param, 2), 2, '');
            if (\strtolower(\trim($key)) === 'charset')
                return \trim(\trim($value), '"');
        }

        return '';
    }

    /**
     * Makes a value from a server safe to put in an exception message: control characters are removed and the
     * result is at most 100 characters long.
     */
    public static function printable(#[\SensitiveParameter] string $value): string
    {
        $value = (string) \preg_replace('/[\x00-\x1F\x7F]+/', '', $value);
        return \strlen($value) > 100 ? \substr($value, 0, 97) . '...' : $value;
    }
}
