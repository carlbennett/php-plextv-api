<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Auth;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \CarlBennett\PlexTvAPI\Internal\Validate;

/**
 * Signing users in to Plex.tv with a PIN, and checking their tokens.
 */
final class Auth
{
    private const string INTERACTIVE_AUTH_URL = 'https://app.plex.tv/auth#';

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

        try
        {
            Validate::url($base, 'Auth::$forward_url_base', ['https'], ['http'], allowQuery: false, allowFragment: false);
        }
        catch (\InvalidArgumentException $e)
        {
            // a configuration error rather than a bad argument, so it is reported like a missing client identifier
            throw new PlexTvAPIException('Auth::$forward_url_base must be an absolute https URL without credentials, query, or fragment', 0, $e);
        }

        $endpoint = \str_starts_with(self::$forward_url_endpoint, '/') ? self::$forward_url_endpoint : '/' . self::$forward_url_endpoint;
        return \rtrim($base, '/') . $endpoint;
    }

    /**
     * Requests a sign-in PIN from Plex.tv. This connects to the Plex.tv API.
     *
     * POST /api/v2/pins[?strong=true]
     *
     * @param bool $strong Whether to request a strong (long, single-use) PIN, as the interactive sign-in page needs.
     * @throws PlexTvAPIException if Config::$client_id is not set, the request fails, or the reply is not a PIN.
     */
    public static function createPin(bool $strong = true): Pin
    {
        // Plex replies 201 Created
        $json = PlexRequest::json('POST', '/api/v2/pins', null, $strong ? ['strong' => 'true'] : [], null, [200, 201]);
        return new Pin(Reply::object($json, 'PIN reply'));
    }

    /**
     * Gets a PIN's current state, including the user's token once they have signed in. This connects to the Plex.tv
     * API. Prefer Pin::check(), which refuses to poll an expired PIN.
     *
     * GET /api/v2/pins/{id}?code=...
     *
     * @param int $id The PIN's id, from Pin::getId().
     * @param string $code The PIN's code, from Pin::getCode().
     * @throws \InvalidArgumentException if the id or code is malformed, before anything is sent.
     * @throws \CarlBennett\PlexTvAPI\Exceptions\NotFoundException if the PIN is unknown or has expired.
     * @throws PlexTvAPIException if the request fails or the reply is not a PIN.
     */
    public static function checkPin(int $id, #[\SensitiveParameter] string $code): Pin
    {
        $id = Validate::positiveId($id, 'the PIN id');
        $code = Validate::identifier($code, 'the PIN code');

        // Plex.tv only takes the code in the query string, so the request must not follow a redirect with it
        $json = PlexRequest::json('GET', '/api/v2/pins/{id}', null, ['code' => $code], null, [200], ['id' => $id], redactQuery: true);
        return new Pin(Reply::object($json, 'PIN reply'));
    }

    /**
     * Builds the Plex.tv page to send a user to, to sign in with a PIN.
     *
     * @param Pin $pin The PIN from createPin().
     * @param string $forwardUrl Where Plex.tv sends the user afterwards, such as getForwardUrl(). It must be an
     *     absolute https URL (http only for localhost) without credentials or fragment; never take it from the request,
     *     which would make the sign-in page an open redirect.
     * @return string The fully qualified url to send the user to.
     * @throws \InvalidArgumentException if the forward URL is not acceptable.
     * @throws PlexTvAPIException if Config::$client_id is not set.
     */
    public static function getInteractiveAuthUrl(#[\SensitiveParameter] Pin $pin, string $forwardUrl): string
    {
        Validate::url($forwardUrl, 'the forward URL', ['https'], ['http'], allowFragment: false);

        $args = [
            'clientID' => Config::requireClientId(),
            'code' => $pin->getCode(),
            'forwardUrl' => $forwardUrl,
            'context' => ['device' => ['product' => Config::$product]],
        ];
        return \sprintf('%s?%s', self::INTERACTIVE_AUTH_URL, \http_build_query($args, '', '&', \PHP_QUERY_RFC3986));
    }

    /**
     * Verifies a stored user access token for validity. This connects to the Plex.tv API.
     *
     * @param string $user_access_token The stored access token.
     * @return bool True if access token is valid, false if Plex.tv rejects it (401). An empty token is not valid, so it
     *     gives false without a request.
     * @throws PlexTvAPIException for any other failure, such as a transport error or another status code.
     */
    public static function verifyUserAccessToken(#[\SensitiveParameter] string $user_access_token): bool
    {
        if ($user_access_token === '') return false;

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
