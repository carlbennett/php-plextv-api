<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \CarlBennett\PlexTvAPI\Internal\Validate;
use \XMLReader;

/**
 * A share of one of the account's servers with another user: which libraries they get and what they may do.
 *
 * The reply also carries the share's access token; it is never stored.
 */
final readonly class SharedServer implements \JsonSerializable
{
    private const string PATH = '/api/servers/{machineId}/shared_servers';
    private const string ITEM_PATH = '/api/servers/{machineId}/shared_servers/{id}';

    /**
     * Pass as the library section ids to share every library of the server, including ones added later. An empty
     * list is rejected, so a filter that unexpectedly matches nothing cannot share everything by accident.
     */
    public const string ALL_LIBRARIES = 'all';

    private ?\DateTimeImmutable $acceptedAt;
    private bool $allLibraries;
    private ?string $email;
    private int $id;
    private ?\DateTimeImmutable $invitedAt;
    private ?string $name;
    private bool $owned;
    /** @var list<SharedSection> */
    private array $sections;
    private SharingSettings $settings;
    private ?int $userId;
    private ?string $username;

    /**
     * @param array<mixed> $data The attributes of a SharedServer element.
     * @param list<SharedSection> $sections The Section elements inside it.
     * @throws UnexpectedResponseException if id is missing, or an attribute has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data, array $sections = [])
    {
        $attributes = new Attributes($data, 'SharedServer');
        $this->acceptedAt = $attributes->nullableDateTime('acceptedAt');
        $this->allLibraries = $attributes->bool('allLibraries');
        $this->email = $attributes->nullableString('email');
        $this->id = $attributes->int('id');
        $this->invitedAt = $attributes->nullableDateTime('invitedAt');
        $this->name = $attributes->nullableString('name');
        $this->owned = $attributes->bool('owned');
        $this->sections = $sections;
        $this->settings = SharingSettings::fromAttributes($data);
        $this->userId = $attributes->nullableInt('userID');
        $this->username = $attributes->nullableString('username');
    }

    /**
     * Gets the shares of a server that the token's account owns. This connects to the Plex.tv API.
     *
     * GET /api/servers/{machineId}/shared_servers
     *
     * @param string $token The server owner's access token.
     * @param string $machineId The server's machine identifier, from Resource::getClientIdentifier().
     * @return list<self>
     * @throws \InvalidArgumentException if the machine identifier is malformed, before anything is sent.
     * @throws PlexTvAPIException if the request fails or the reply cannot be parsed.
     */
    public static function getSharedServers(#[\SensitiveParameter] string $token, string $machineId): array
    {
        $machineId = Validate::identifier($machineId, 'the machine identifier');
        $shares = [];
        PlexRequest::xml('GET', self::PATH, $token, [], self::reader($shares), ['machineId' => $machineId]);
        return $shares;
    }

    /**
     * Shares a server with a user by email address or Plex username. This connects to the Plex.tv API.
     *
     * POST /api/servers/{machineId}/shared_servers
     *
     * @param string $token The server owner's access token.
     * @param string $machineId The server's machine identifier, from Resource::getClientIdentifier().
     * @param string $emailOrUsername Who to invite.
     * @param non-empty-list<int>|self::ALL_LIBRARIES $librarySectionIds Ids from LibrarySection::getSections(), or
     *     SharedServer::ALL_LIBRARIES to share every library.
     * @param ?SharingSettings $settings What the user may do; null for the defaults (nothing extra allowed).
     * @return self The new share, as Plex.tv returns it.
     * @throws \InvalidArgumentException if an argument is malformed, before anything is sent.
     * @throws PlexTvAPIException if the request fails or the reply cannot be parsed.
     */
    public static function invite(#[\SensitiveParameter] string $token, string $machineId, string $emailOrUsername, array|string $librarySectionIds, ?SharingSettings $settings = null): self
    {
        $machineId = Validate::identifier($machineId, 'the machine identifier');
        $invitee = \trim($emailOrUsername);
        if ($invitee === '' || \strlen($invitee) > 255 || \preg_match('/[\x00-\x1F\x7F]/', $invitee) === 1 || !\mb_check_encoding($invitee, 'UTF-8'))
            throw new \InvalidArgumentException('the email address or username must be 1 to 255 printable UTF-8 characters');

        $body = [
            'server_id' => $machineId,
            'shared_server' => ['library_section_ids' => self::sectionIds($librarySectionIds), 'invited_email' => $invitee],
            'sharing_settings' => ($settings ?? new SharingSettings())->toRequestBody(),
        ];

        $context = 'POST ' . self::PATH;
        $reply = PlexRequest::send('POST', self::PATH, $token, [], $body, 'application/json', [200, 201], ['machineId' => $machineId], 'application/xml');
        $charset = HttpRequest::expectReply($reply, 'application/xml', [200, 201], $context);

        $shares = [];
        Reply::readXml($reply['reply'], $charset, $context, self::reader($shares));
        if ($shares === [])
            throw new UnexpectedResponseException($context . ': reply has no SharedServer');

        return $shares[0];
    }

    /**
     * Changes which libraries a share includes and, optionally, its settings. This connects to the Plex.tv API.
     *
     * PUT /api/servers/{machineId}/shared_servers/{id}
     *
     * @param string $token The server owner's access token.
     * @param string $machineId The server's machine identifier.
     * @param int $sharedServerId The share's id, from getId().
     * @param non-empty-list<int>|self::ALL_LIBRARIES $librarySectionIds Ids from LibrarySection::getSections(), or
     *     SharedServer::ALL_LIBRARIES to share every library.
     * @param ?SharingSettings $settings New settings, or null to leave them unchanged.
     * @throws \InvalidArgumentException if an argument is malformed, before anything is sent.
     * @throws NotFoundException if the share does not exist.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function update(#[\SensitiveParameter] string $token, string $machineId, int $sharedServerId, array|string $librarySectionIds, ?SharingSettings $settings = null): void
    {
        $machineId = Validate::identifier($machineId, 'the machine identifier');
        $sharedServerId = Validate::positiveId($sharedServerId, 'the shared server id');

        $body = ['server_id' => $machineId, 'shared_server' => ['library_section_ids' => self::sectionIds($librarySectionIds)]];
        if ($settings !== null)
            $body['sharing_settings'] = $settings->toRequestBody();

        PlexRequest::send('PUT', self::ITEM_PATH, $token, [], $body, 'application/json', [200, 201, 204],
            ['machineId' => $machineId, 'id' => $sharedServerId], 'application/xml');
    }

    /**
     * Stops sharing a server with a user. This is irreversible: the user must be invited again. This connects to the
     * Plex.tv API.
     *
     * DELETE /api/servers/{machineId}/shared_servers/{id}
     *
     * @param string $token The server owner's access token.
     * @param string $machineId The server's machine identifier.
     * @param int $sharedServerId The share's id, from getId().
     * @throws \InvalidArgumentException if an argument is malformed, before anything is sent.
     * @throws NotFoundException if the share does not exist.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function remove(#[\SensitiveParameter] string $token, string $machineId, int $sharedServerId): void
    {
        $machineId = Validate::identifier($machineId, 'the machine identifier');
        $sharedServerId = Validate::positiveId($sharedServerId, 'the shared server id');

        PlexRequest::send('DELETE', self::ITEM_PATH, $token, [], null, '', [200, 204],
            ['machineId' => $machineId, 'id' => $sharedServerId], 'application/xml');
    }

    /**
     * @param array<mixed>|string $ids Typed loosely, so that callers without static analysis are checked too.
     * @return list<int> The ids to send; an empty list is how Plex.tv spells "every library".
     * @throws \InvalidArgumentException unless it is SharedServer::ALL_LIBRARIES or a non-empty list of positive ints.
     */
    private static function sectionIds(array|string $ids): array
    {
        if ($ids === self::ALL_LIBRARIES) return [];
        if (!\is_array($ids) || $ids === [] || !\array_is_list($ids))
            throw new \InvalidArgumentException('the library section ids must be a non-empty list, or SharedServer::ALL_LIBRARIES');

        $checked = [];
        foreach ($ids as $id)
        {
            if (!\is_int($id))
                throw new \InvalidArgumentException('each library section id must be an int');

            $checked[] = Validate::positiveId($id, 'each library section id');
        }

        return $checked;
    }

    /**
     * @param list<self> $shares Receives each SharedServer element as it is read.
     * @return \Closure(XMLReader): void
     */
    private static function reader(array &$shares): \Closure
    {
        $current = null;
        $sections = [];

        return function (XMLReader $xml) use (&$shares, &$current, &$sections): void {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->name === 'SharedServer')
            {
                $current = Reply::attributes($xml);
                $sections = [];
                if ($xml->isEmptyElement)
                {
                    $shares[] = new self($current);
                    $current = null;
                }
            }
            else if ($xml->nodeType === XMLReader::ELEMENT && $xml->name === 'Section' && $current !== null)
            {
                $sections[] = new SharedSection(Reply::attributes($xml));
            }
            else if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->name === 'SharedServer' && $current !== null)
            {
                $shares[] = new self($current, $sections);
                $current = null;
            }
        };
    }

    public function getAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    /**
     * @return ?string The invited user's email address. This is personal data.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * @return int The share's id, as used by update() and remove().
     */
    public function getId(): int
    {
        return $this->id;
    }

    public function getInvitedAt(): ?\DateTimeImmutable
    {
        return $this->invitedAt;
    }

    /**
     * @return ?string The server's name.
     */
    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * @return list<SharedSection> The server's library sections, each saying whether it is shared.
     */
    public function getSections(): array
    {
        return $this->sections;
    }

    public function getSettings(): SharingSettings
    {
        return $this->settings;
    }

    /**
     * @return ?int The Plex.tv id of the user the server is shared with.
     */
    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    /**
     * @return bool Whether every library of the server is shared.
     */
    public function hasAllLibraries(): bool
    {
        return $this->allLibraries;
    }

    public function isOwned(): bool
    {
        return $this->owned;
    }

    /**
     * The result includes the user's email address, which is personal data. It never includes a token.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'userID' => $this->userId,
            'username' => $this->username,
            'email' => $this->email,
            'name' => $this->name,
            'owned' => $this->owned,
            'allLibraries' => $this->allLibraries,
            'invitedAt' => $this->invitedAt?->format(\DATE_ATOM),
            'acceptedAt' => $this->acceptedAt?->format(\DATE_ATOM),
            'settings' => $this->settings,
            'sections' => $this->sections,
        ];
    }
}
