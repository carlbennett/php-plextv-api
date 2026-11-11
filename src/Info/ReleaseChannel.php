<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Info;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * A software release channel, such as "Public" or "Beta".
 */
final readonly class ReleaseChannel implements \JsonSerializable
{
    private int $id;
    private string $name;
    private bool $public;

    /**
     * @param string $name The channel's name.
     * @param array<mixed> $data The channel object, holding id and public.
     * @throws UnexpectedResponseException if id is missing, or a field has the wrong type.
     */
    public function __construct(string $name, #[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'ReleaseChannel');
        $this->id = $attributes->int('id');
        $this->name = $name;
        $this->public = $attributes->bool('public');
    }

    /**
     * Gets the release channels. This connects to the Plex.tv API; no token is needed.
     *
     * GET /api/v2/release_channels
     *
     * @return list<self> Sorted by name.
     * @throws PlexTvAPIException if the request fails or the reply is not an object of channels.
     */
    public static function getReleaseChannels(): array
    {
        $json = PlexRequest::json('GET', '/api/v2/release_channels', null, [], null, [200], [], false);

        $channels = [];
        foreach (Reply::object($json, 'Release channels reply') as $name => $channel)
            $channels[] = new self((string) $name, Reply::object($channel, 'ReleaseChannel'));

        \usort($channels, fn (self $a, self $b): int => \strcmp($a->name, $b->name));
        return $channels;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isPublic(): bool
    {
        return $this->public;
    }

    /**
     * @return array{name: string, id: int, public: bool}
     */
    public function jsonSerialize(): array
    {
        return ['name' => $this->name, 'id' => $this->id, 'public' => $this->public];
    }
}
