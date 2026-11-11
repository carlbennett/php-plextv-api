<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * A server that a shared user has been added to, as listed inside a User.
 */
final readonly class UserServer implements \JsonSerializable
{
    private bool $allLibraries;
    private int $id;
    private ?\DateTimeImmutable $lastSeenAt;
    private string $machineIdentifier;
    private string $name;
    private int $numLibraries;
    private bool $owned;
    private bool $pending;
    private int $serverId;

    /**
     * @param array<mixed> $data The attributes of a Server element from the Plex.tv users API.
     * @throws UnexpectedResponseException if a required attribute is missing or invalid.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Server');
        $this->allLibraries = $attributes->bool('allLibraries');
        $this->id = $attributes->int('id');
        $this->lastSeenAt = $attributes->nullableDateTime('lastSeenAt');
        $this->machineIdentifier = $attributes->nonEmptyString('machineIdentifier');
        $this->name = $attributes->string('name');
        $this->numLibraries = $attributes->nullableInt('numLibraries') ?? 0;
        $this->owned = $attributes->bool('owned');
        $this->pending = $attributes->bool('pending');
        $this->serverId = $attributes->int('serverId');
    }

    /**
     * @return int The id of this share, as used by SharedServer::update() and SharedServer::remove().
     */
    public function getId(): int
    {
        return $this->id;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    /**
     * @return string The server's machine identifier, as used by SharedServer and LibrarySection.
     */
    public function getMachineIdentifier(): string
    {
        return $this->machineIdentifier;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return int The number of libraries shared with the user.
     */
    public function getNumLibraries(): int
    {
        return $this->numLibraries;
    }

    /**
     * @return int Plex.tv's id for the server.
     */
    public function getServerId(): int
    {
        return $this->serverId;
    }

    /**
     * @return bool Whether every library of the server is shared with the user.
     */
    public function hasAllLibraries(): bool
    {
        return $this->allLibraries;
    }

    /**
     * @return bool Whether the user owns the server.
     */
    public function isOwned(): bool
    {
        return $this->owned;
    }

    /**
     * @return bool Whether the user has not accepted the invitation yet.
     */
    public function isPending(): bool
    {
        return $this->pending;
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'allLibraries' => $this->allLibraries,
            'id' => $this->id,
            'lastSeenAt' => $this->lastSeenAt?->format(\DATE_ATOM),
            'machineIdentifier' => $this->machineIdentifier,
            'name' => $this->name,
            'numLibraries' => $this->numLibraries,
            'owned' => $this->owned,
            'pending' => $this->pending,
            'serverId' => $this->serverId,
        ];
    }
}
