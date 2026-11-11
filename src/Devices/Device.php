<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Devices;

use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \CarlBennett\PlexTvAPI\Internal\Validate;

/**
 * A device that has signed in to the account: an app, a player, or a server. Any device token in the reply is never
 * stored.
 */
final readonly class Device implements \JsonSerializable
{
    private string $clientIdentifier;
    private ?\DateTimeImmutable $createdAt;
    private ?string $device;
    private int $id;
    private ?\DateTimeImmutable $lastSeenAt;
    private string $name;
    private ?string $platform;
    private ?string $platformVersion;
    private ?string $product;
    private ?string $productVersion;
    /** @var list<string> */
    private array $provides;
    private ?string $publicAddress;

    /**
     * @param array<mixed> $data A device object from /api/v2/devices. Unknown fields are ignored.
     * @throws UnexpectedResponseException if id or clientIdentifier is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Device');
        $this->clientIdentifier = $attributes->nonEmptyString('clientIdentifier');
        $this->createdAt = $attributes->nullableDateTime('createdAt');
        $this->device = $attributes->nullableString('device');
        $this->id = $attributes->int('id');
        $this->lastSeenAt = $attributes->nullableDateTime('lastSeenAt');
        $this->name = $attributes->nullableString('name') ?? '';
        $this->platform = $attributes->nullableString('platform');
        $this->platformVersion = $attributes->nullableString('platformVersion');
        $this->product = $attributes->nullableString('product');
        $this->productVersion = $attributes->nullableString('productVersion');
        $this->provides = \array_values(\array_filter(\array_map('\trim', \explode(',', $attributes->nullableString('provides') ?? ''))));
        $this->publicAddress = $attributes->nullableString('publicAddress');
    }

    /**
     * Gets the devices that have signed in to the token's account. This connects to the Plex.tv API.
     *
     * GET /api/v2/devices
     *
     * @param string $token The user's access token.
     * @return list<self>
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException if the token is not accepted.
     * @throws PlexTvAPIException if the request fails or the reply is not a list of devices.
     */
    public static function getDevices(#[\SensitiveParameter] string $token): array
    {
        $json = PlexRequest::json('GET', '/api/v2/devices', $token, [], null, [200]);
        $list = \array_is_list($json) ? $json : Reply::list($json['devices'] ?? null, 'Devices reply');

        $devices = [];
        foreach ($list as $device)
            $devices[] = new self(Reply::object($device, 'Device'));

        return $devices;
    }

    /**
     * Removes one device from the account, signing it out. This is irreversible: the device must sign in again. This
     * connects to the Plex.tv API.
     *
     * DELETE /api/v2/devices/{id}
     *
     * @param string $token The user's access token.
     * @param int $id The device's id, from getId().
     * @throws \InvalidArgumentException if the id is not greater than zero, before anything is sent.
     * @throws NotFoundException if the device does not exist.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function delete(#[\SensitiveParameter] string $token, int $id): void
    {
        $id = Validate::positiveId($id, 'the device id');
        PlexRequest::send('DELETE', '/api/v2/devices/{id}', $token, [], null, '', [200, 204], ['id' => $id]);
    }

    /**
     * @return string The device's unique identifier (its X-Plex-Client-Identifier).
     */
    public function getClientIdentifier(): string
    {
        return $this->clientIdentifier;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDevice(): ?string
    {
        return $this->device;
    }

    /**
     * @return int The device's id, as used by delete().
     */
    public function getId(): int
    {
        return $this->id;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPlatform(): ?string
    {
        return $this->platform;
    }

    public function getPlatformVersion(): ?string
    {
        return $this->platformVersion;
    }

    public function getProduct(): ?string
    {
        return $this->product;
    }

    public function getProductVersion(): ?string
    {
        return $this->productVersion;
    }

    /**
     * @return list<string> What the device provides, such as "server", "player", or "client".
     */
    public function getProvides(): array
    {
        return $this->provides;
    }

    /**
     * @return ?string The public IP address the device last connected from.
     */
    public function getPublicAddress(): ?string
    {
        return $this->publicAddress;
    }

    /**
     * The result never includes a token.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'clientIdentifier' => $this->clientIdentifier,
            'product' => $this->product,
            'productVersion' => $this->productVersion,
            'platform' => $this->platform,
            'platformVersion' => $this->platformVersion,
            'device' => $this->device,
            'provides' => $this->provides,
            'publicAddress' => $this->publicAddress,
            'createdAt' => $this->createdAt?->format(\DATE_ATOM),
            'lastSeenAt' => $this->lastSeenAt?->format(\DATE_ATOM),
        ];
    }
}
