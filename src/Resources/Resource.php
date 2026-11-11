<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Resources;

use \CarlBennett\PlexTvAPI\Auth\Secret;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * A device registered to an account, or shared with it: a Plex Media Server, a player, or another client.
 *
 * A server's access token is a secret for that server only: it is held in a Secret, left out of JSON and dumps, and
 * must only be sent to the server's own connection URIs, never to Plex.tv.
 */
final readonly class Resource implements \JsonSerializable
{
    private ?Secret $accessToken;
    private string $clientIdentifier;
    /** @var list<Connection> */
    private array $connections;
    private ?\DateTimeImmutable $createdAt;
    private ?string $device;
    private bool $home;
    private bool $httpsRequired;
    private ?\DateTimeImmutable $lastSeenAt;
    private string $name;
    private bool $owned;
    private ?int $ownerId;
    private ?string $platform;
    private ?string $platformVersion;
    private bool $present;
    private ?string $product;
    private ?string $productVersion;
    /** @var list<string> */
    private array $provides;
    private ?string $publicAddress;
    private bool $publicAddressMatches;
    private bool $relayAllowed;
    private ?string $sourceTitle;

    /**
     * @param array<mixed> $data A resource object from /api/v2/resources. Unknown fields are ignored, and connections
     *     whose URI is unsafe or malformed are left out.
     * @throws UnexpectedResponseException if name or clientIdentifier is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Resource');
        $token = $attributes->nullableString('accessToken');
        $this->accessToken = $token === null ? null : new Secret($token);
        $this->clientIdentifier = $attributes->nonEmptyString('clientIdentifier');
        $this->createdAt = $attributes->nullableDateTime('createdAt');
        $this->device = $attributes->nullableString('device');
        $this->home = $attributes->bool('home');
        $this->httpsRequired = $attributes->bool('httpsRequired');
        $this->lastSeenAt = $attributes->nullableDateTime('lastSeenAt');
        $this->name = $attributes->string('name');
        $this->owned = $attributes->bool('owned');
        $this->ownerId = $attributes->nullableInt('ownerId');
        $this->platform = $attributes->nullableString('platform');
        $this->platformVersion = $attributes->nullableString('platformVersion');
        $this->present = $attributes->bool('presence');
        $this->product = $attributes->nullableString('product');
        $this->productVersion = $attributes->nullableString('productVersion');
        $this->provides = \array_values(\array_filter(\array_map('\trim', \explode(',', $attributes->nullableString('provides') ?? ''))));
        $this->publicAddress = $attributes->nullableString('publicAddress');
        $this->publicAddressMatches = $attributes->bool('publicAddressMatches');
        $this->relayAllowed = $attributes->bool('relay');
        $this->sourceTitle = $attributes->nullableString('sourceTitle');

        $connections = [];
        foreach ($attributes->list('connections') as $connection)
        {
            if (!\is_array($connection)) continue;

            try
            {
                $connections[] = new Connection($connection);
            }
            catch (UnexpectedResponseException)
            {
                continue; // an unusable or unsafe connection is left out, not fatal
            }
        }
        $this->connections = $connections;
    }

    /**
     * Gets the devices registered to, or shared with, the token's account. This connects to the Plex.tv API.
     *
     * GET /api/v2/resources?includeHttps=1&includeRelay=1&includeIPv6=1
     *
     * @param string $token The user's access token.
     * @return list<self>
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException if the token is not accepted.
     * @throws PlexTvAPIException if the request fails or the reply is not a list of resources.
     */
    public static function getResources(#[\SensitiveParameter] string $token): array
    {
        $json = PlexRequest::json('GET', '/api/v2/resources', $token, ['includeHttps' => 1, 'includeRelay' => 1, 'includeIPv6' => 1], null, [200]);

        $resources = [];
        foreach (Reply::list($json, 'Resources reply') as $resource)
            $resources[] = new self(Reply::object($resource, 'Resource'));

        return $resources;
    }

    /**
     * Gets the Plex Media Servers that the token's account owns or has been given access to. This connects to the
     * Plex.tv API; see getResources().
     *
     * @param string $token The user's access token.
     * @return list<self> The resources that provide "server".
     * @throws PlexTvAPIException if the request fails or the reply is not a list of resources.
     */
    public static function getServers(#[\SensitiveParameter] string $token): array
    {
        return \array_values(\array_filter(self::getResources($token), fn (self $resource): bool => $resource->provides('server')));
    }

    /**
     * Picks the best connection, without making any network request. See getConnectionsByPreference().
     *
     * @param bool $allowInsecure Whether a plain http connection may be returned. Leave false unless you accept
     *     sending the server's token unencrypted.
     * @param bool $allowRelay Whether a connection through a Plex relay may be returned.
     * @param ?bool $allowPrivateAddresses Whether a connection to a loopback, private, link-local, or other reserved
     *     address may be returned; null means only for a resource the account owns. See getConnectionsByPreference().
     * @return ?Connection The most preferred connection, or null if none qualifies.
     */
    public function getBestConnection(bool $allowInsecure = false, bool $allowRelay = true, ?bool $allowPrivateAddresses = null): ?Connection
    {
        return $this->getConnectionsByPreference($allowInsecure, $allowRelay, $allowPrivateAddresses)[0] ?? null;
    }

    /**
     * Orders the connections from most to least preferred, without making any network request.
     *
     * Plain http connections are left out unless $allowInsecure is true and the resource does not require https.
     * Relay connections are left out unless $allowRelay is true and the resource allows relaying. Connections to a
     * loopback, private (RFC 1918 or IPv6 ULA), link-local (including cloud metadata addresses), or other reserved
     * address are left out unless $allowPrivateAddresses is true. By default they are allowed only for a resource the
     * account owns, where reaching a server on the local network is normal; for a resource shared by someone else,
     * its owner chooses the connection URIs and could otherwise point the app at hosts on its internal network.
     * Literal IP addresses, "localhost", and plex.direct names (which encode an IP address) are recognised; other
     * host names are not resolved and may still lead to private addresses. The rest are
     * ordered by: direct before relay; local before remote when the caller shares the server's public address
     * (publicAddressMatches()), otherwise remote before local; https before http; IPv4 before IPv6; and finally the
     * order Plex.tv listed them in.
     *
     * @param bool $allowInsecure Whether plain http connections may be included.
     * @param bool $allowRelay Whether connections through a Plex relay may be included.
     * @param ?bool $allowPrivateAddresses Whether connections to private or reserved addresses may be included; null
     *     means only for a resource the account owns.
     * @return list<Connection>
     */
    public function getConnectionsByPreference(bool $allowInsecure = false, bool $allowRelay = true, ?bool $allowPrivateAddresses = null): array
    {
        $allowPrivate = $allowPrivateAddresses ?? $this->owned;
        $allowHttp = $allowInsecure && !$this->httpsRequired;
        $allowRelay = $allowRelay && $this->relayAllowed;

        $ranked = [];
        foreach ($this->connections as $index => $connection)
        {
            if (!$connection->isSecure() && !$allowHttp) continue;
            if ($connection->isRelay() && !$allowRelay) continue;
            if (!$allowPrivate && $connection->isPrivateAddress()) continue;

            $ranked[] = [[
                $connection->isRelay() ? 1 : 0,
                $connection->isLocal() === $this->publicAddressMatches ? 0 : 1,
                $connection->isSecure() ? 0 : 1,
                $connection->isIPv6() ? 1 : 0,
                $index,
            ], $connection];
        }

        \usort($ranked, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        return \array_map(fn (array $entry): Connection => $entry[1], $ranked);
    }

    /**
     * @return ?Secret The resource's own access token, for requests to its connection URIs only; null if the reply
     *     had none, which is normal for devices other than servers.
     */
    public function getAccessToken(): ?Secret
    {
        return $this->accessToken;
    }

    /**
     * @return string The resource's unique identifier; for a server, its machine identifier.
     */
    public function getClientIdentifier(): string
    {
        return $this->clientIdentifier;
    }

    /**
     * @return list<Connection> The usable connections, in the order Plex.tv listed them.
     */
    public function getConnections(): array
    {
        return $this->connections;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDevice(): ?string
    {
        return $this->device;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return ?int The Plex.tv user id of the owner, for a resource shared with the account; null if owned.
     */
    public function getOwnerId(): ?int
    {
        return $this->ownerId;
    }

    public function getPlatform(): ?string
    {
        return $this->platform;
    }

    public function getPlatformVersion(): ?string
    {
        return $this->platformVersion;
    }

    /**
     * @return ?string The product, such as "Plex Media Server".
     */
    public function getProduct(): ?string
    {
        return $this->product;
    }

    public function getProductVersion(): ?string
    {
        return $this->productVersion;
    }

    /**
     * @return list<string> What the resource provides, such as "server", "player", or "client".
     */
    public function getProvides(): array
    {
        return $this->provides;
    }

    /**
     * @return ?string The public IP address the resource last connected to Plex.tv from.
     */
    public function getPublicAddress(): ?string
    {
        return $this->publicAddress;
    }

    /**
     * @return ?string The owner's name, for a resource shared with the account.
     */
    public function getSourceTitle(): ?string
    {
        return $this->sourceTitle;
    }

    /**
     * @return bool Whether the resource belongs to the same Plex Home as the account.
     */
    public function isHome(): bool
    {
        return $this->home;
    }

    /**
     * @return bool Whether the resource only accepts https connections.
     */
    public function isHttpsRequired(): bool
    {
        return $this->httpsRequired;
    }

    /**
     * @return bool Whether the account owns the resource.
     */
    public function isOwned(): bool
    {
        return $this->owned;
    }

    /**
     * @return bool Whether the resource is currently connected to Plex.tv.
     */
    public function isPresent(): bool
    {
        return $this->present;
    }

    /**
     * @return bool Whether the resource may be reached through a Plex relay.
     */
    public function isRelayAllowed(): bool
    {
        return $this->relayAllowed;
    }

    /**
     * @param string $capability Such as "server" or "player".
     */
    public function provides(string $capability): bool
    {
        return \in_array($capability, $this->provides, true);
    }

    /**
     * @return bool Whether the request that fetched this resource came from the resource's own public address, so
     *     its local connections are likely reachable.
     */
    public function publicAddressMatches(): bool
    {
        return $this->publicAddressMatches;
    }

    /**
     * @return array<string, mixed> The fields of jsonSerialize(), with the access token shown as redacted.
     */
    public function __debugInfo(): array
    {
        return ['accessToken' => $this->accessToken === null ? null : Secret::REDACTED] + $this->jsonSerialize();
    }

    /**
     * The result never includes the access token.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'name' => $this->name,
            'clientIdentifier' => $this->clientIdentifier,
            'product' => $this->product,
            'productVersion' => $this->productVersion,
            'platform' => $this->platform,
            'platformVersion' => $this->platformVersion,
            'device' => $this->device,
            'provides' => $this->provides,
            'owned' => $this->owned,
            'home' => $this->home,
            'presence' => $this->present,
            'httpsRequired' => $this->httpsRequired,
            'relay' => $this->relayAllowed,
            'publicAddress' => $this->publicAddress,
            'publicAddressMatches' => $this->publicAddressMatches,
            'ownerId' => $this->ownerId,
            'sourceTitle' => $this->sourceTitle,
            'createdAt' => $this->createdAt?->format(\DATE_ATOM),
            'lastSeenAt' => $this->lastSeenAt?->format(\DATE_ATOM),
            'connections' => $this->connections,
        ];
    }
}
