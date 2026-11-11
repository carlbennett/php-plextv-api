<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Account;

use \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;

/**
 * The account's webhooks: URLs that Plex Media Servers POST playback and library events to. Webhooks need Plex Pass;
 * without it Plex.tv replies 403, which throws ForbiddenException.
 *
 * Plex sends account and server details to these URLs, so new URLs must use https unless the caller explicitly
 * allows plain http.
 */
final class Webhooks
{
    private const string PATH = '/api/v2/user/webhooks';

    /** The longest webhook URL accepted. */
    public const int MAX_URL_LENGTH = 2048;

    private function __construct() {}

    /**
     * Gets the account's webhook URLs. This connects to the Plex.tv API.
     *
     * GET /api/v2/user/webhooks
     *
     * @param string $token The user's access token.
     * @return list<string>
     * @throws ForbiddenException if the account does not have Plex Pass.
     * @throws PlexTvAPIException if the request fails or the reply is not a list of webhooks.
     */
    public static function get(#[\SensitiveParameter] string $token): array
    {
        $json = PlexRequest::json('GET', self::PATH, $token, [], null, [200]);
        if (!\array_is_list($json))
            throw new UnexpectedResponseException('Webhooks reply is not a JSON list');

        $urls = [];
        foreach ($json as $webhook)
        {
            $url = \is_string($webhook) ? $webhook : (\is_array($webhook) ? (new Attributes($webhook, 'Webhook'))->nullableString('url') : null);
            if ($url === null)
                throw new UnexpectedResponseException('Webhook is missing its url attribute');

            $urls[] = $url;
        }

        return $urls;
    }

    /**
     * Replaces the account's webhook URLs; an empty list removes them all. This connects to the Plex.tv API.
     *
     * POST /api/v2/user/webhooks
     *
     * @param string $token The user's access token.
     * @param list<string> $urls The complete new list of URLs.
     * @param bool $allowInsecure Whether plain http URLs are accepted. Leave false unless the receiver cannot use https.
     * @throws \InvalidArgumentException if a URL is not acceptable, before anything is sent.
     * @throws ForbiddenException if the account does not have Plex Pass.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function set(#[\SensitiveParameter] string $token, array $urls, bool $allowInsecure = false): void
    {
        self::post($token, self::validateAll($urls, $allowInsecure));
    }

    /**
     * @param array<mixed> $urls Typed loosely, so that callers without static analysis are checked too.
     * @return list<non-empty-string> The URLs without duplicates.
     * @throws \InvalidArgumentException unless it is a list of acceptable URLs.
     */
    private static function validateAll(array $urls, bool $allowInsecure): array
    {
        if (!\array_is_list($urls))
            throw new \InvalidArgumentException('the webhook URLs must be a list');

        $checked = [];
        foreach ($urls as $url)
        {
            if (!\is_string($url))
                throw new \InvalidArgumentException('each webhook URL must be a string');

            $checked[] = self::validate($url, $allowInsecure);
        }

        return \array_values(\array_unique($checked));
    }

    /**
     * Adds a webhook URL, unless the account already has it. This connects to the Plex.tv API, reading the list and,
     * when it changes, writing it back.
     *
     * @param string $token The user's access token.
     * @param string $url The URL to add.
     * @param bool $allowInsecure Whether a plain http URL is accepted.
     * @throws \InvalidArgumentException if the URL is not acceptable, before anything is sent.
     * @throws ForbiddenException if the account does not have Plex Pass.
     * @throws PlexTvAPIException if a request fails.
     */
    public static function add(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $url, bool $allowInsecure = false): void
    {
        $url = self::validate($url, $allowInsecure);
        $urls = self::get($token);
        if (\in_array($url, $urls, true)) return;

        $urls[] = $url;
        self::post($token, $urls);
    }

    /**
     * Removes one webhook URL, matched exactly. Nothing is sent if the account does not have it. This connects to the
     * Plex.tv API, reading the list and, when it changes, writing it back.
     *
     * @param string $token The user's access token.
     * @param string $url The exact URL to remove.
     * @throws \InvalidArgumentException if the URL is empty, before anything is sent.
     * @throws ForbiddenException if the account does not have Plex Pass.
     * @throws PlexTvAPIException if a request fails.
     */
    public static function remove(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $url): void
    {
        if ($url === '')
            throw new \InvalidArgumentException('the webhook URL to remove must not be empty');

        $urls = self::get($token);
        $kept = \array_values(\array_filter($urls, fn (string $existing): bool => $existing !== $url));
        if (\count($kept) === \count($urls)) return;

        self::post($token, $kept);
    }

    /**
     * Checks a webhook URL: absolute, https (or http when allowed), with a host and no credentials, at most
     * MAX_URL_LENGTH characters.
     *
     * @return non-empty-string
     * @throws \InvalidArgumentException if the URL is not acceptable. The message does not repeat the URL.
     */
    public static function validate(#[\SensitiveParameter] string $url, bool $allowInsecure = false): string
    {
        if ($url === '' || \strlen($url) > self::MAX_URL_LENGTH || \preg_match('/[\x00-\x20\x7F]/', $url) === 1)
            throw new \InvalidArgumentException(\sprintf('a webhook URL must be 1 to %d characters without spaces or control characters', self::MAX_URL_LENGTH));

        $parts = \parse_url($url);
        $scheme = \strtolower($parts['scheme'] ?? '');
        if ($parts === false || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass']))
            throw new \InvalidArgumentException('a webhook URL must be absolute, with a host and no credentials');

        if ($scheme !== 'https' && !($scheme === 'http' && $allowInsecure))
            throw new \InvalidArgumentException($scheme === 'http'
                ? 'a webhook URL must use https; pass allowInsecure: true to accept http'
                : 'a webhook URL must use https');

        return $url;
    }

    /**
     * @param list<string> $urls
     */
    private static function post(#[\SensitiveParameter] string $token, array $urls): void
    {
        PlexRequest::send('POST', self::PATH, $token, [], ['urls' => $urls], '', [200, 201, 204]);
    }
}
