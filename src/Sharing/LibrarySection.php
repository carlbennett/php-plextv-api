<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \CarlBennett\PlexTvAPI\Internal\Validate;
use \XMLReader;

/**
 * A library section of a server owned by the account, as Plex.tv knows it. Its id is what SharedServer::invite()
 * and SharedServer::update() take.
 */
final readonly class LibrarySection implements \JsonSerializable
{
    private int $id;
    private ?string $key;
    private string $title;
    private string $type;

    /**
     * @param array<mixed> $data The attributes of a Section element.
     * @throws UnexpectedResponseException if id is missing, or an attribute has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Section');
        $this->id = $attributes->int('id');
        $this->key = $attributes->nullableString('key');
        $this->title = $attributes->nullableString('title') ?? '';
        $this->type = $attributes->nullableString('type') ?? '';
    }

    /**
     * Gets the library sections of a server that the token's account owns. This connects to the Plex.tv API.
     *
     * GET /api/servers/{machineId}
     *
     * @param string $token The server owner's access token.
     * @param string $machineId The server's machine identifier, from Resource::getClientIdentifier().
     * @return list<self>
     * @throws \InvalidArgumentException if the machine identifier is malformed, before anything is sent.
     * @throws PlexTvAPIException if the request fails or the reply cannot be parsed.
     */
    public static function getSections(#[\SensitiveParameter] string $token, string $machineId): array
    {
        $machineId = Validate::identifier($machineId, 'the machine identifier');

        $sections = [];
        PlexRequest::xml('GET', '/api/servers/{machineId}', $token, [], function (XMLReader $xml) use (&$sections): void {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->name === 'Section')
                $sections[] = new self(Reply::attributes($xml));
        }, ['machineId' => $machineId]);

        return $sections;
    }

    /**
     * @return int The section id, as used in library section id lists.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return ?string The section's key on the server itself.
     */
    public function getKey(): ?string
    {
        return $this->key;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    /**
     * @return string Such as "movie", "show", "artist", or "photo".
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @return array{id: int, key: ?string, title: string, type: string}
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'title' => $this->title, 'type' => $this->type];
    }
}
