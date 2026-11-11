<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Resources;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * One way to reach a Resource, such as a local or remote address of a Plex Media Server.
 *
 * The URI comes from Plex.tv and is validated: it must be an http or https URL with a host and no credentials, and its
 * scheme must match the connection's protocol. The library never connects to it.
 */
final readonly class Connection implements \JsonSerializable
{
    private string $address;
    private bool $ipv6;
    private bool $privateAddress;
    private bool $local;
    private int $port;
    private string $protocol;
    private bool $relay;
    private string $uri;

    /**
     * @param array<mixed> $data A connection object from /api/v2/resources.
     * @throws UnexpectedResponseException if a field is missing or invalid, or the URI is unsafe.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Connection');
        $this->address = $attributes->nonEmptyString('address');
        $this->ipv6 = $attributes->bool('IPv6');
        $this->local = $attributes->bool('local');
        $this->relay = $attributes->bool('relay');

        $this->port = $attributes->int('port');
        if ($this->port < 1 || $this->port > 65535)
            throw new UnexpectedResponseException('Connection has an out-of-range port attribute');

        $this->protocol = \strtolower($attributes->nonEmptyString('protocol'));
        $this->uri = $attributes->nonEmptyString('uri');

        $parts = \preg_match('/[\x00-\x20\x7F]/', $this->uri) === 0 ? \parse_url($this->uri) : false;
        $scheme = \strtolower($parts['scheme'] ?? '');
        if ($parts === false || !\in_array($scheme, ['http', 'https'], true) || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['pass']))
            throw new UnexpectedResponseException('Connection has an unsafe uri attribute');

        if ($scheme !== $this->protocol)
            throw new UnexpectedResponseException('Connection has a protocol attribute that does not match its uri');

        $this->privateAddress = self::isPrivateHost($parts['host']);
    }

    /**
     * @return string The IP address or host name of the connection.
     */
    public function getAddress(): string
    {
        return $this->address;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    /**
     * @return string "https" or "http".
     */
    public function getProtocol(): string
    {
        return $this->protocol;
    }

    /**
     * @return string The URL to reach the resource at, such as "https://1-2-3-4.abc.plex.direct:32400".
     */
    public function getUri(): string
    {
        return $this->uri;
    }

    /**
     * @return bool Whether the connection uses https.
     */
    public function isSecure(): bool
    {
        return $this->protocol === 'https';
    }

    /**
     * @return bool Whether the URI's host is a loopback, private, link-local, or other reserved address, or a name
     *     known to stand for one ("localhost", or a plex.direct name that encodes such an address). Other names are
     *     not resolved.
     */
    public function isPrivateAddress(): bool
    {
        return $this->privateAddress;
    }

    /**
     * Classifies a host name or IP literal without resolving it.
     */
    public static function isPrivateHost(string $host): bool
    {
        $host = \strtolower(\rtrim(\trim($host, '[]'), '.'));
        if ($host === 'localhost' || \str_ends_with($host, '.localhost')) return true;

        // plex.direct names encode the address in their first label: 192-168-1-10.<hash>.plex.direct
        if (\str_ends_with($host, '.plex.direct'))
        {
            $label = \explode('.', $host)[0];
            $ipv4 = \str_replace('-', '.', $label);
            $ipv6 = \str_replace('-', ':', $label);
            if (\filter_var($ipv4, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) !== false) $host = $ipv4;
            else if (\filter_var($ipv6, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) !== false) $host = $ipv6;
        }

        if (\filter_var($host, \FILTER_VALIDATE_IP) === false) return false;

        // carrier-grade NAT space (100.64.0.0/10), used by overlay networks such as Tailscale, is not public either
        $long = \ip2long($host);
        if ($long !== false && ($long & 0xFFC00000) === 0x64400000) return true;

        return \filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) === false;
    }

    public function isIPv6(): bool
    {
        return $this->ipv6;
    }

    /**
     * @return bool Whether the address is on the resource's local network.
     */
    public function isLocal(): bool
    {
        return $this->local;
    }

    /**
     * @return bool Whether the connection goes through a Plex relay, which is slower and bandwidth-limited.
     */
    public function isRelay(): bool
    {
        return $this->relay;
    }

    /**
     * @return array{protocol: string, address: string, port: int, uri: string, local: bool, relay: bool, IPv6: bool}
     */
    public function jsonSerialize(): array
    {
        return [
            'protocol' => $this->protocol,
            'address' => $this->address,
            'port' => $this->port,
            'uri' => $this->uri,
            'local' => $this->local,
            'relay' => $this->relay,
            'IPv6' => $this->ipv6,
        ];
    }
}
