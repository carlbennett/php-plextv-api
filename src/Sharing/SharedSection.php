<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * A library section of a server, as listed inside a SharedServer, with whether it is shared with that user.
 */
final readonly class SharedSection implements \JsonSerializable
{
    private int $id;
    private ?string $key;
    private bool $shared;
    private string $title;
    private string $type;

    /**
     * @param array<mixed> $data The attributes of a Section element inside a SharedServer.
     * @throws UnexpectedResponseException if id is missing, or an attribute has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Section');
        $this->id = $attributes->int('id');
        $this->key = $attributes->nullableString('key');
        $this->shared = $attributes->bool('shared');
        $this->title = $attributes->nullableString('title') ?? '';
        $this->type = $attributes->nullableString('type') ?? '';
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

    public function isShared(): bool
    {
        return $this->shared;
    }

    /**
     * @return array{id: int, key: ?string, title: string, type: string, shared: bool}
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'title' => $this->title, 'type' => $this->type, 'shared' => $this->shared];
    }
}
