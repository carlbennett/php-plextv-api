<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Info;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * A feature flag that Plex.tv publishes, such as one that a Plex Pass subscription unlocks.
 */
final readonly class Feature implements \JsonSerializable
{
    private string $id;
    private string $uuid;

    /**
     * @param array<mixed> $data A feature object from /api/v2/features.
     * @throws UnexpectedResponseException if id is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'Feature');
        $this->id = $attributes->nonEmptyString('id');
        $this->uuid = $attributes->nullableString('uuid') ?? '';
    }

    /**
     * Gets the features Plex.tv publishes. This connects to the Plex.tv API; no token is needed.
     *
     * GET /api/v2/features
     *
     * @return list<self>
     * @throws PlexTvAPIException if the request fails or the reply is not a list of features.
     */
    public static function getFeatures(): array
    {
        $json = PlexRequest::json('GET', '/api/v2/features', null, [], null, [200], [], false);

        $features = [];
        foreach (Reply::list($json, 'Features reply') as $feature)
            $features[] = new self(Reply::object($feature, 'Feature'));

        return $features;
    }

    /**
     * @return string The feature's name, such as "webhooks".
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @return string The feature's uuid, or an empty string if the reply had none.
     */
    public function getUuid(): string
    {
        return $this->uuid;
    }

    /**
     * @return array{id: string, uuid: string}
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'uuid' => $this->uuid];
    }
}
