<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Home;

use \CarlBennett\PlexTvAPI\Auth\Secret;
use \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \CarlBennett\PlexTvAPI\Internal\Validate;

/**
 * A member of a Plex Home: the administrator, another Plex account, a managed user, or the guest.
 */
final readonly class HomeUser implements \JsonSerializable
{
    private bool $admin;
    private ?string $email;
    private bool $guest;
    private int $id;
    private bool $protected;
    private bool $restricted;
    private ?string $restrictionProfile;
    private ?string $thumb;
    private string $title;
    private ?string $username;
    private string $uuid;

    /**
     * @param array<mixed> $data A home user object from /api/v2/home/users. Unknown fields, including any token, are
     *     ignored.
     * @throws UnexpectedResponseException if id, uuid, or title is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'HomeUser');
        $this->admin = $attributes->bool('admin');
        $this->email = $attributes->nullableString('email');
        $this->guest = $attributes->bool('guest');
        $this->id = $attributes->int('id');
        $this->protected = $attributes->bool('protected');
        $this->restricted = $attributes->bool('restricted');
        $this->restrictionProfile = $attributes->nullableString('restrictionProfile');
        $this->thumb = $attributes->nullableString('thumb');
        $this->title = $attributes->string('title');
        $this->username = $attributes->nullableString('username');
        $this->uuid = $attributes->nonEmptyString('uuid');
    }

    /**
     * Gets the members of the token's Plex Home. This connects to the Plex.tv API.
     *
     * GET /api/v2/home/users
     *
     * @param string $token The access token of a Plex Home member, usually its administrator.
     * @return list<self>
     * @throws UnauthorizedException if the token is not accepted.
     * @throws PlexTvAPIException if the request fails or the reply is not a list of users.
     */
    public static function getHomeUsers(#[\SensitiveParameter] string $token): array
    {
        $json = PlexRequest::json('GET', '/api/v2/home/users', $token, [], null, [200]);

        // Plex.tv replies with the home object holding a "users" list; accept a bare list as well
        $list = \array_is_list($json) ? $json : Reply::list($json['users'] ?? null, 'Home users reply');

        $users = [];
        foreach ($list as $user)
            $users[] = new self(Reply::object($user, 'HomeUser'));

        return $users;
    }

    /**
     * Switches to another member of the token's Plex Home and gets that member's token. This connects to the Plex.tv
     * API. The caller's token stays valid and unchanged; nothing is stored. A wrong PIN is not retried.
     *
     * POST /api/v2/home/users/{uuid}/switch
     *
     * @param string $token The access token of a Plex Home member, usually its administrator.
     * @param string $uuid The uuid of the member to switch to, from getUuid().
     * @param ?string $pin The member's four-digit PIN when isProtected(), sent in the request body; null for none.
     * @return Secret The member's access token.
     * @throws \InvalidArgumentException if the uuid or PIN is malformed, before anything is sent.
     * @throws UnauthorizedException if Plex.tv refuses the switch (401 or 403), for example for a wrong PIN.
     * @throws PlexTvAPIException if the request fails or the reply has no token.
     */
    public static function switchUser(#[\SensitiveParameter] string $token, string $uuid, #[\SensitiveParameter] ?string $pin = null): Secret
    {
        $uuid = Validate::identifier($uuid, 'the home user uuid');
        $form = $pin === null ? null : ['pin' => Validate::homePin($pin)];

        try
        {
            $json = PlexRequest::json('POST', '/api/v2/home/users/{uuid}/switch', $token, [], $form, [200, 201], ['uuid' => $uuid]);
        }
        catch (ForbiddenException $e)
        {
            throw new UnauthorizedException($e->getStatusCode(), $e->getMessage(), $e);
        }

        $attributes = new Attributes(Reply::object($json, 'Home user switch reply'), 'Home user switch reply');
        $switched = $attributes->nullableString('authToken') ?? $attributes->nullableString('authenticationToken');
        if ($switched === null)
            throw new UnexpectedResponseException('Home user switch reply is missing its authToken attribute');

        return new Secret($switched);
    }

    /**
     * @return ?string The member's email address, for members with a Plex account. This is personal data.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return ?string The parental restriction profile of a managed user, such as "little_kid".
     */
    public function getRestrictionProfile(): ?string
    {
        return $this->restrictionProfile;
    }

    /**
     * @return ?string The URL of the member's avatar. The library never fetches it.
     */
    public function getThumb(): ?string
    {
        return $this->thumb;
    }

    /**
     * @return string The name to show for the member.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return ?string The member's Plex username; null for a managed user.
     */
    public function getUsername(): ?string
    {
        return $this->username;
    }

    /**
     * @return string The member's identifier, used by switchUser().
     */
    public function getUuid(): string
    {
        return $this->uuid;
    }

    /**
     * @return bool Whether the member administers the Plex Home.
     */
    public function isAdmin(): bool
    {
        return $this->admin;
    }

    /**
     * @return bool Whether the member is the Plex Home's guest user.
     */
    public function isGuest(): bool
    {
        return $this->guest;
    }

    /**
     * @return bool Whether switching to the member needs a PIN.
     */
    public function isProtected(): bool
    {
        return $this->protected;
    }

    /**
     * @return bool Whether the member is a managed user with parental restrictions.
     */
    public function isRestricted(): bool
    {
        return $this->restricted;
    }

    /**
     * The result includes the member's email address, which is personal data; remove it before logging or sharing.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'admin' => $this->admin,
            'email' => $this->email,
            'guest' => $this->guest,
            'id' => $this->id,
            'protected' => $this->protected,
            'restricted' => $this->restricted,
            'restrictionProfile' => $this->restrictionProfile,
            'thumb' => $this->thumb,
            'title' => $this->title,
            'username' => $this->username,
            'uuid' => $this->uuid,
        ];
    }
}
