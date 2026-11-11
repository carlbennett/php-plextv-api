<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Auth;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;

class Auth
{
    const PLEXTV_API_INTERACTIVE_AUTH = 'https://app.plex.tv/auth#';

    public static string $forward_url_endpoint = '/plex/auth';

    /**
     * The absolute URL of your app to return users to after Plex.tv authentication, such as "https://example.com".
     * It must use https; plain http is accepted only for localhost. getForwardUrl() requires it, because building the
     * URL from the request would trust the client-supplied Host header.
     */
    public static ?string $forward_url_base = null;

    private function __construct() {}

    /**
     * Generates a random v4 UUID string for client identification.
     * From Plex:
     * The Client Identifier identifies the specific instance of your app. A random string or UUID is
     * sufficient here. There are no hard requirements for Client Identifier length or format, but once one
     * is generated the client should store and re-use this identifier for subsequent requests.
     *
     * @return string The v4 UUID.
     */
    public static function generateClientId(): string
    {
        return \Ramsey\Uuid\Uuid::uuid4()->toString();
    }

    /**
     * Requests a PIN code from the Plex.tv API. This connects to the Plex.tv API.
     *
     * @return array{int, string} The PIN id and code from Plex.tv.
     * @throws PlexTvAPIException if the request fails or the reply is not a PIN.
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException if the reply has no id or code.
     */
    public static function generatePINCode(): array
    {
        // Plex replies 201 Created
        $json = PlexRequest::json('POST', '/api/v2/pins', null, ['strong' => 'true'], null, [200, 201]);
        $pin = new Attributes($json, 'PIN reply');

        try
        {
            return [$pin->int('id'), $pin->nonEmptyString('code')];
        }
        catch (UnexpectedResponseException $e)
        {
            throw new UnexpectedResponseException('PIN reply is missing its id or code', 0, $e);
        }
    }

    /**
     * Generates the url to send the user back to us after Plex.tv authentication.
     *
     * @return string Auth::$forward_url_base followed by Auth::$forward_url_endpoint.
     * @throws PlexTvAPIException if Auth::$forward_url_base is not set, or is not an absolute https URL (or an http
     *     URL for localhost) without credentials, query, or fragment.
     */
    public static function getForwardUrl(): string
    {
        $base = self::$forward_url_base;
        if ($base === null || $base === '')
            throw new PlexTvAPIException('Auth::$forward_url_base must be set to the absolute https URL of your app');

        $parts = \preg_match('/[\x00-\x20\x7F]/', $base) === 0 ? \parse_url($base) : false;
        $scheme = \strtolower($parts['scheme'] ?? '');
        $host = \strtolower(\trim($parts['host'] ?? '', '[]'));
        $local = \in_array($host, ['localhost', '127.0.0.1', '::1'], true);

        if ($parts === false || $host === '' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || !($scheme === 'https' || ($scheme === 'http' && $local)))
            throw new PlexTvAPIException('Auth::$forward_url_base must be an absolute https URL without credentials, query, or fragment');

        $endpoint = \str_starts_with(self::$forward_url_endpoint, '/') ? self::$forward_url_endpoint : '/' . self::$forward_url_endpoint;
        return \rtrim($base, '/') . $endpoint;
    }

    /**
     * Generate an interactive authentication url to send to an end user. Initiates the first step to getting a user access token.
     *
     * @param string $client_id The client identification generated and stored by us.
     * @param string $pin_code The PIN code from Auth::generatePINCode().
     * @param string $forward_url The fully qualified url endpoint to return the user to.
     * @param string $app_name The name of our application.
     * @return string The fully qualified url to send the user to for authenticating with Plex.tv.
     */
    public static function getInteractiveAuthUrl(string $client_id, #[\SensitiveParameter] string $pin_code, string $forward_url, string $app_name): string
    {
        $args = [
            'clientID' => $client_id,
            'code' => $pin_code,
            'forwardUrl' => $forward_url,
            'context' => ['device' => ['product' => $app_name]],
        ];
        return \sprintf('%s?%s', self::PLEXTV_API_INTERACTIVE_AUTH, \http_build_query($args, '', '&', \PHP_QUERY_RFC3986));
    }

    /**
     * Verifies a PIN code returned from the user and gets the user access token. This connects to the Plex.tv API.
     *
     * @param string $pin_id The pin identification from storage.
     * @param string $pin_code The PIN code from Auth::generatePINCode().
     * @return ?string The user's access token, or null if the user has not signed in yet.
     * @throws PlexTvAPIException if the PIN id is not numeric, or the request fails.
     */
    public static function verifyPINCode(#[\SensitiveParameter] string $pin_id, #[\SensitiveParameter] string $pin_code): ?string
    {
        if (!\ctype_digit($pin_id))
            throw new PlexTvAPIException('PIN id must be numeric');

        $json = PlexRequest::json('GET', '/api/v2/pins/{id}', null, ['code' => $pin_code], null, [200], ['id' => $pin_id]);
        return (new Attributes($json, 'PIN reply'))->nullableString('authToken');
    }

    /**
     * Verifies a stored user access token for validity. This connects to the Plex.tv API.
     *
     * @param string $user_access_token The stored access token.
     * @return bool True if access token is valid, false if Plex.tv rejects it (401).
     * @throws PlexTvAPIException for any other failure, such as a transport error or another status code.
     */
    public static function verifyUserAccessToken(#[\SensitiveParameter] string $user_access_token): bool
    {
        try
        {
            PlexRequest::send('GET', '/api/v2/user', $user_access_token, okCodes: [200]);
            return true;
        }
        catch (UnauthorizedException)
        {
            return false;
        }
    }
}
