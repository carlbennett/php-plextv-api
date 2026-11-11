<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Account;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * Whether the account opts out of sharing playback and library statistics with Plex.
 */
final readonly class PrivacySettings implements \JsonSerializable
{
    private const string PATH = '/api/v2/user/privacy';

    private bool $optOutLibraryStats;
    private bool $optOutPlayback;

    /**
     * @param array<mixed> $data The privacy object from Plex.tv. Other fields, such as metrics, are ignored.
     * @throws UnexpectedResponseException if a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'PrivacySettings');
        $this->optOutLibraryStats = $attributes->bool('optOutLibraryStats');
        $this->optOutPlayback = $attributes->bool('optOutPlayback');
    }

    /**
     * Gets the account's privacy settings. This connects to the Plex.tv API.
     *
     * GET /api/v2/user/privacy
     *
     * @param string $token The user's access token.
     * @throws PlexTvAPIException if the request fails or the reply is not privacy settings.
     */
    public static function get(#[\SensitiveParameter] string $token): self
    {
        $json = PlexRequest::json('GET', self::PATH, $token, [], null, [200]);
        return new self(Reply::object($json, 'Privacy reply'));
    }

    /**
     * Changes the account's privacy settings. Only the settings given are sent; when both are null, nothing is sent.
     * This connects to the Plex.tv API.
     *
     * PUT /api/v2/user/privacy
     *
     * @param string $token The user's access token.
     * @param ?bool $optOutPlayback Whether to opt out of playback statistics; null leaves it unchanged.
     * @param ?bool $optOutLibraryStats Whether to opt out of library statistics; null leaves it unchanged.
     * @throws PlexTvAPIException if the request fails.
     */
    public static function update(#[\SensitiveParameter] string $token, ?bool $optOutPlayback = null, ?bool $optOutLibraryStats = null): void
    {
        $form = [];
        if ($optOutPlayback !== null) $form['optOutPlayback'] = (int) $optOutPlayback;
        if ($optOutLibraryStats !== null) $form['optOutLibraryStats'] = (int) $optOutLibraryStats;
        if ($form === []) return;

        PlexRequest::send('PUT', self::PATH, $token, [], $form, '', [200, 201, 204]);
    }

    public function getOptOutLibraryStats(): bool
    {
        return $this->optOutLibraryStats;
    }

    public function getOptOutPlayback(): bool
    {
        return $this->optOutPlayback;
    }

    /**
     * @return array{optOutPlayback: bool, optOutLibraryStats: bool}
     */
    public function jsonSerialize(): array
    {
        return ['optOutPlayback' => $this->optOutPlayback, 'optOutLibraryStats' => $this->optOutLibraryStats];
    }
}
