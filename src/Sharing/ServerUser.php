<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * A user with access to a Plex Media Server, as Plex.tv lists them to the server itself.
 */
final readonly class ServerUser implements \JsonSerializable
{
    private ?string $email;
    private int $id;
    private ?string $thumb;
    private ?string $title;
    private ?string $username;
    private ?string $uuid;

    /**
     * @param array<mixed> $data A user object from /api/v2/server/users. Unknown fields, including tokens, are ignored.
     * @throws UnexpectedResponseException if id is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'ServerUser');
        $this->email = $attributes->nullableString('email');
        $this->id = $attributes->int('id');
        $this->thumb = $attributes->nullableString('thumb');
        $this->title = $attributes->nullableString('title');
        $this->username = $attributes->nullableString('username');
        $this->uuid = $attributes->nullableString('uuid');
    }

    /**
     * Gets the users with access to a server, authenticating as the server. This connects to the Plex.tv API.
     *
     * GET /api/v2/server/users
     *
     * @param string $serverToken The Plex Media Server's own Plex.tv token (its PlexOnlineToken). Do not pass
     *     Resource::getAccessToken(): that token is for requests to the server itself, never to Plex.tv.
     * @return list<self>
     * @throws \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException if the token is not a server token.
     * @throws PlexTvAPIException if the request fails or the reply is not a list of users.
     */
    public static function getServerUsers(#[\SensitiveParameter] string $serverToken): array
    {
        $json = PlexRequest::json('GET', '/api/v2/server/users', $serverToken, [], null, [200]);
        $list = \array_is_list($json) ? $json : Reply::list($json['users'] ?? null, 'Server users reply');

        $users = [];
        foreach ($list as $user)
            $users[] = new self(Reply::object($user, 'ServerUser'));

        return $users;
    }

    /**
     * @return ?string The user's email address. This is personal data.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getThumb(): ?string
    {
        return $this->thumb;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function getUuid(): ?string
    {
        return $this->uuid;
    }

    /**
     * The result includes the user's email address, which is personal data. It never includes a token.
     *
     * @return array<string, int|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'username' => $this->username,
            'title' => $this->title,
            'email' => $this->email,
            'thumb' => $this->thumb,
        ];
    }
}
