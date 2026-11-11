<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Account;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * The Plex.tv account that a token belongs to.
 *
 * The reply also carries the account's token and other credentials; they are never stored on this object.
 */
final readonly class Account implements \JsonSerializable
{
    private ?string $country;
    private ?string $email;
    /** @var list<string> */
    private array $entitlements;
    private ?string $friendlyName;
    private bool $guest;
    private bool $home;
    private bool $homeAdmin;
    private int $homeSize;
    private int $id;
    private ?\DateTimeImmutable $joinedAt;
    private ?string $locale;
    private int $maxHomeSize;
    private bool $protected;
    private bool $restricted;
    /** @var list<string> */
    private array $roles;
    private ?Subscription $subscription;
    private ?string $thumb;
    private string $title;
    private bool $twoFactorEnabled;
    private string $username;
    private string $uuid;

    /**
     * @param array<mixed> $data A decoded Plex.tv account object. Unknown fields are ignored.
     * @throws UnexpectedResponseException if id, uuid, username, or title is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Account');
        $this->country = $attributes->nullableString('country');
        $this->email = $attributes->nullableString('email');
        $this->entitlements = self::strings($attributes, 'entitlements');
        $this->friendlyName = $attributes->nullableString('friendlyName');
        $this->guest = $attributes->bool('guest');
        $this->home = $attributes->bool('home');
        $this->homeAdmin = $attributes->bool('homeAdmin');
        $this->homeSize = $attributes->nullableInt('homeSize') ?? 0;
        $this->id = $attributes->int('id');
        $this->joinedAt = $attributes->nullableDateTime('joinedAt');
        $this->locale = $attributes->nullableString('locale');
        $this->maxHomeSize = $attributes->nullableInt('maxHomeSize') ?? 0;
        $this->protected = $attributes->bool('protected');
        $this->restricted = $attributes->bool('restricted');
        $this->roles = self::strings($attributes, 'roles');
        $subscription = $attributes->nullableObject('subscription');
        $this->subscription = $subscription === null || $subscription === [] ? null : new Subscription($subscription);
        $this->thumb = $attributes->nullableString('thumb');
        $this->title = $attributes->string('title');
        $this->twoFactorEnabled = $attributes->bool('twoFactorEnabled');
        $this->username = $attributes->string('username');
        $this->uuid = $attributes->nonEmptyString('uuid');
    }

    /**
     * Gets the account that a token belongs to. This connects to the Plex.tv API.
     *
     * GET /api/v2/user?includeSubscriptions=1&includeProviders=1
     *
     * @param string $token The user's access token.
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException if the token is not accepted.
     * @throws PlexTvAPIException if the request fails or the reply is not an account.
     */
    public static function get(#[\SensitiveParameter] string $token): self
    {
        $json = PlexRequest::json('GET', '/api/v2/user', $token, ['includeSubscriptions' => 1, 'includeProviders' => 1], null, [200]);
        return new self(Reply::object($json, 'Account reply'));
    }

    /**
     * Reads a list of names, sent either as a list or as an object holding the list under the same key.
     *
     * @return list<string>
     */
    private static function strings(Attributes $attributes, string $name): array
    {
        try
        {
            return $attributes->stringList($name);
        }
        catch (UnexpectedResponseException $e)
        {
            $object = $attributes->nullableObject($name);
            if ($object === null) throw $e;
        }

        return (new Attributes($object, 'Account ' . $name))->stringList($name);
    }

    /**
     * @return ?string The two-letter country code of the account, such as "US".
     */
    public function getCountry(): ?string
    {
        return $this->country;
    }

    /**
     * @return ?string The account's email address. This is personal data.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * @return list<string> The platforms and features the account is entitled to, such as "ios".
     */
    public function getEntitlements(): array
    {
        return $this->entitlements;
    }

    public function getFriendlyName(): ?string
    {
        return $this->friendlyName;
    }

    /**
     * @return int The number of members of the account's Plex Home, or 0 if it has none.
     */
    public function getHomeSize(): int
    {
        return $this->homeSize;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getJoinedAt(): ?\DateTimeImmutable
    {
        return $this->joinedAt;
    }

    /**
     * @return ?string The account's language, such as "en".
     */
    public function getLocale(): ?string
    {
        return $this->locale;
    }

    /**
     * @return int The most members the account's Plex Home may have, or 0 if unknown.
     */
    public function getMaxHomeSize(): int
    {
        return $this->maxHomeSize;
    }

    /**
     * @return list<string> The account's roles, such as "plexpass".
     */
    public function getRoles(): array
    {
        return $this->roles;
    }

    /**
     * @return ?Subscription The account's Plex Pass subscription, or null if the reply has none.
     */
    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    /**
     * @return ?string The URL of the account's avatar. The library never fetches it.
     */
    public function getThumb(): ?string
    {
        return $this->thumb;
    }

    /**
     * @return string The name to show for the account.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    /**
     * @return string Plex.tv's unique identifier for the account.
     */
    public function getUuid(): string
    {
        return $this->uuid;
    }

    /**
     * @return bool Whether the account has an active Plex Pass subscription.
     */
    public function hasPlexPass(): bool
    {
        return $this->subscription?->isActive() ?? false;
    }

    /**
     * @return bool Whether the account is the guest user of a Plex Home.
     */
    public function isGuest(): bool
    {
        return $this->guest;
    }

    /**
     * @return bool Whether the account belongs to a Plex Home.
     */
    public function isHome(): bool
    {
        return $this->home;
    }

    /**
     * @return bool Whether the account is the administrator of its Plex Home.
     */
    public function isHomeAdmin(): bool
    {
        return $this->homeAdmin;
    }

    /**
     * @return bool Whether switching to the account needs a PIN.
     */
    public function isProtected(): bool
    {
        return $this->protected;
    }

    /**
     * @return bool Whether the account is a managed user with parental restrictions.
     */
    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    public function isTwoFactorEnabled(): bool
    {
        return $this->twoFactorEnabled;
    }

    /**
     * The result includes the account's email address, which is personal data; remove it before logging or sharing.
     * It never includes a token.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'country' => $this->country,
            'email' => $this->email,
            'entitlements' => $this->entitlements,
            'friendlyName' => $this->friendlyName,
            'guest' => $this->guest,
            'home' => $this->home,
            'homeAdmin' => $this->homeAdmin,
            'homeSize' => $this->homeSize,
            'id' => $this->id,
            'joinedAt' => $this->joinedAt?->format(\DATE_ATOM),
            'locale' => $this->locale,
            'maxHomeSize' => $this->maxHomeSize,
            'protected' => $this->protected,
            'restricted' => $this->restricted,
            'roles' => $this->roles,
            'subscription' => $this->subscription,
            'thumb' => $this->thumb,
            'title' => $this->title,
            'twoFactorEnabled' => $this->twoFactorEnabled,
            'username' => $this->username,
            'uuid' => $this->uuid,
        ];
    }
}
