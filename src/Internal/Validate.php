<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Internal;

/**
 * Validates caller-supplied values before they reach a request. Messages name the parameter, never its value.
 *
 * @internal
 */
final class Validate
{
    private function __construct() {}

    /**
     * Checks an identifier used as a path segment, such as a machine identifier, client identifier, or Plex user uuid
     * (which is not an RFC 4122 UUID, but 16 or more hex digits).
     *
     * @return non-empty-string
     * @throws \InvalidArgumentException unless it is 1 to 128 letters, digits, "_", or "-".
     */
    public static function identifier(#[\SensitiveParameter] string $value, string $name): string
    {
        if (\preg_match('/^[A-Za-z0-9_-]{1,128}\z/', $value) !== 1)
            throw new \InvalidArgumentException(\sprintf('%s must be 1 to 128 letters, digits, "_", or "-"', $name));

        return $value;
    }

    /**
     * @return positive-int
     * @throws \InvalidArgumentException unless it is greater than zero.
     */
    public static function positiveId(#[\SensitiveParameter] int $value, string $name): int
    {
        if ($value <= 0)
            throw new \InvalidArgumentException(\sprintf('%s must be greater than zero', $name));

        return $value;
    }

    /** Host names that count as this machine, for which plain http is sometimes allowed. */
    public const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1'];

    /**
     * Checks an absolute URL: no spaces or control characters, a scheme from the allowed ones, a host, and no user
     * name or password. Messages name the URL's role, never the URL.
     *
     * @param string $name The URL's role in messages, such as "the forward URL".
     * @param list<string> $schemes Lower-case schemes allowed for any host.
     * @param list<string> $loopbackSchemes Lower-case schemes allowed only for a loopback host (LOOPBACK_HOSTS).
     * @param bool $allowPath Whether a path other than "/" may be present.
     * @param bool $allowQuery Whether a query string may be present.
     * @param bool $allowFragment Whether a fragment may be present.
     * @param int $maxLength The longest URL accepted, in bytes.
     * @return array{url: non-empty-string, scheme: string, host: string} The URL, and its scheme and host in lower
     *     case with IPv6 brackets removed.
     * @throws \InvalidArgumentException if the URL is not acceptable.
     */
    public static function url(
        #[\SensitiveParameter] string $url,
        string $name,
        array $schemes,
        array $loopbackSchemes = [],
        bool $allowPath = true,
        bool $allowQuery = true,
        bool $allowFragment = true,
        int $maxLength = 2048
    ): array
    {
        if ($url === '' || \strlen($url) > $maxLength || \preg_match('/[\x00-\x20\x7F]/', $url) === 1)
            throw new \InvalidArgumentException(\sprintf('%s must be 1 to %d characters without spaces or control characters', $name, $maxLength));

        $parts = \parse_url($url);
        $host = \strtolower(\trim($parts['host'] ?? '', '[]'));
        if ($parts === false || !isset($parts['scheme']) || $host === '' || isset($parts['user']) || isset($parts['pass']))
            throw new \InvalidArgumentException(\sprintf('%s must be absolute, with a host and no credentials', $name));

        $scheme = \strtolower($parts['scheme']);
        $loopback = \in_array($host, self::LOOPBACK_HOSTS, true);
        if (!\in_array($scheme, $schemes, true) && !($loopback && \in_array($scheme, $loopbackSchemes, true)))
            throw new \InvalidArgumentException(\sprintf('%s must use %s%s', $name, \implode(' or ', $schemes),
                $loopbackSchemes === [] ? '' : \sprintf(' (or %s for localhost)', \implode(' or ', $loopbackSchemes))));

        if ((!$allowPath && ($parts['path'] ?? '') !== '' && $parts['path'] !== '/')
            || (!$allowQuery && isset($parts['query'])) || (!$allowFragment && isset($parts['fragment'])))
            throw new \InvalidArgumentException(\sprintf('%s must not have %s', $name,
                \implode(', ', \array_filter([$allowPath ? '' : 'a path', $allowQuery ? '' : 'a query', $allowFragment ? '' : 'a fragment']))));

        return ['url' => $url, 'scheme' => $scheme, 'host' => $host];
    }

    /**
     * Checks a Plex Home PIN.
     *
     * @return non-empty-string
     * @throws \InvalidArgumentException unless it is exactly four digits.
     */
    public static function homePin(#[\SensitiveParameter] string $pin): string
    {
        if (\preg_match('/^\d{4}\z/', $pin) !== 1)
            throw new \InvalidArgumentException('the PIN must be exactly four digits');

        return $pin;
    }
}
