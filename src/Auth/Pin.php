<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Auth;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * A sign-in PIN from Auth::createPin(). Send the user to Auth::getInteractiveAuthUrl(), then poll check() until
 * isAuthorized(), and stop once isExpired().
 *
 * After the user signs in, the PIN carries their access token, held in a Secret and left out of JSON and dumps. The
 * code is left out of JSON and dumps too: until the PIN expires, it is enough to collect that token.
 */
final readonly class Pin implements \JsonSerializable
{
    private ?Secret $authToken;
    private string $clientIdentifier;
    private string $code;
    private ?\DateTimeImmutable $createdAt;
    private ?\DateTimeImmutable $expiresAt;
    private ?int $expiresIn;
    private int $id;
    /** @var ?array<mixed> */
    private ?array $location;
    private bool $newRegistration;
    private ?string $product;
    private ?string $qr;
    private bool $trusted;

    /**
     * @param array<mixed> $data A PIN object from /api/v2/pins. Unknown fields are ignored.
     * @throws UnexpectedResponseException if id or code is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Pin');
        $token = $attributes->nullableString('authToken');
        $this->authToken = $token === null ? null : new Secret($token);
        $this->clientIdentifier = $attributes->nullableString('clientIdentifier') ?? '';
        $this->code = $attributes->nonEmptyString('code');
        $this->createdAt = $attributes->nullableDateTime('createdAt');
        $this->expiresAt = $attributes->nullableDateTime('expiresAt');
        $this->expiresIn = $attributes->nullableInt('expiresIn');
        $this->id = $attributes->int('id');
        $this->location = $attributes->nullableObject('location');
        $this->newRegistration = $attributes->bool('newRegistration');
        $this->product = $attributes->nullableString('product');
        $this->qr = $attributes->nullableString('qr');
        $this->trusted = $attributes->bool('trusted');
    }

    /**
     * Asks Plex.tv whether the user has signed in with this PIN. This connects to the Plex.tv API.
     *
     * @param ?\DateTimeImmutable $now The current time; null for the clock.
     * @return self The PIN as Plex.tv now sees it; isAuthorized() says whether the user has signed in.
     * @throws PlexTvAPIException if the PIN has expired (before anything is sent), or the request fails.
     */
    public function check(?\DateTimeImmutable $now = null): self
    {
        if ($this->isExpired($now))
            throw new PlexTvAPIException('the PIN has expired; create a new one with Auth::createPin()');

        return Auth::checkPin($this->id, $this->code);
    }

    /**
     * @return ?Secret The user's access token once they have signed in, otherwise null.
     */
    public function getAuthToken(): ?Secret
    {
        return $this->authToken;
    }

    /**
     * @return string The client identifier the PIN was created for.
     */
    public function getClientIdentifier(): string
    {
        return $this->clientIdentifier;
    }

    /**
     * @return string The code the user signs in with. Keep it out of logs until the PIN has expired.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * @return ?\DateTimeImmutable When the PIN expires: expiresAt from Plex.tv, or createdAt plus expiresIn.
     */
    public function getExpiresAt(): ?\DateTimeImmutable
    {
        if ($this->expiresAt !== null) return $this->expiresAt;
        if ($this->createdAt !== null && $this->expiresIn !== null)
            return $this->createdAt->modify(\sprintf('%+d seconds', $this->expiresIn));

        return null;
    }

    /**
     * @return ?int Seconds the PIN was valid for when Plex.tv replied.
     */
    public function getExpiresIn(): ?int
    {
        return $this->expiresIn;
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return ?array<mixed> Where Plex.tv placed the client that created the PIN, as Plex.tv sent it.
     */
    public function getLocation(): ?array
    {
        return $this->location;
    }

    public function getProduct(): ?string
    {
        return $this->product;
    }

    /**
     * @return ?string The URL of a QR code image for signing in. It contains the code, so treat it like getCode(). The
     *     library never fetches it.
     */
    public function getQr(): ?string
    {
        return $this->qr;
    }

    /**
     * @return bool Whether the user has signed in, so getAuthToken() holds their token.
     */
    public function isAuthorized(): bool
    {
        return $this->authToken !== null;
    }

    /**
     * @param ?\DateTimeImmutable $now The time to check against; null for the clock.
     * @return bool Whether the PIN has expired; false when its expiry is unknown.
     */
    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        $expiresAt = $this->getExpiresAt();
        return $expiresAt !== null && ($now ?? new \DateTimeImmutable()) >= $expiresAt;
    }

    public function isNewRegistration(): bool
    {
        return $this->newRegistration;
    }

    public function isTrusted(): bool
    {
        return $this->trusted;
    }

    /**
     * @return array<string, mixed> The fields of jsonSerialize(), with the code and token shown as redacted.
     */
    public function __debugInfo(): array
    {
        return ['code' => Secret::REDACTED, 'qr' => $this->qr === null ? null : Secret::REDACTED, 'authToken' => $this->authToken === null ? null : Secret::REDACTED] + $this->jsonSerialize();
    }

    /**
     * The result never includes the code, which with the id and client identifier lets anyone collect the user's token
     * until the PIN expires, nor the QR URL, which contains the code, nor the access token; "authorized" says whether
     * there is one.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'clientIdentifier' => $this->clientIdentifier,
            'product' => $this->product,
            'trusted' => $this->trusted,
            'newRegistration' => $this->newRegistration,
            'location' => $this->location,
            'createdAt' => $this->createdAt?->format(\DATE_ATOM),
            'expiresAt' => $this->getExpiresAt()?->format(\DATE_ATOM),
            'expiresIn' => $this->expiresIn,
            'authorized' => $this->isAuthorized(),
        ];
    }
}
