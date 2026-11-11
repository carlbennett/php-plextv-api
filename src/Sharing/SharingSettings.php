<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;

/**
 * What a shared user may do on a server, and which content filters restrict them. Filters are Plex filter strings,
 * such as "label=kids"; an empty filter means no restriction.
 */
final readonly class SharingSettings implements \JsonSerializable
{
    /**
     * @throws \InvalidArgumentException if a filter is not UTF-8 text.
     */
    public function __construct(
        private bool $allowSync = false,
        private bool $allowCameraUpload = false,
        private bool $allowChannels = false,
        private bool $allowTuners = false,
        private bool $allowSubtitleAdmin = false,
        private string $filterAll = '',
        private string $filterMovies = '',
        private string $filterMusic = '',
        private string $filterPhotos = '',
        private string $filterTelevision = '',
    )
    {
        foreach ([$filterAll, $filterMovies, $filterMusic, $filterPhotos, $filterTelevision] as $filter)
        {
            if (!\mb_check_encoding($filter, 'UTF-8'))
                throw new \InvalidArgumentException('sharing filters must be UTF-8 text');
        }
    }

    /**
     * Reads the settings from the attributes of a SharedServer element; missing attributes take their defaults.
     *
     * @param array<mixed> $data
     * @throws UnexpectedResponseException if an attribute has the wrong type.
     */
    public static function fromAttributes(#[\SensitiveParameter] array $data): self
    {
        $attributes = new Attributes($data, 'SharedServer');
        return new self(
            $attributes->bool('allowSync'),
            $attributes->bool('allowCameraUpload'),
            $attributes->bool('allowChannels'),
            $attributes->bool('allowTuners'),
            $attributes->bool('allowSubtitleAdmin'),
            $attributes->nullableString('filterAll') ?? '',
            $attributes->nullableString('filterMovies') ?? '',
            $attributes->nullableString('filterMusic') ?? '',
            $attributes->nullableString('filterPhotos') ?? '',
            $attributes->nullableString('filterTelevision') ?? '',
        );
    }

    public function getAllowCameraUpload(): bool
    {
        return $this->allowCameraUpload;
    }

    public function getAllowChannels(): bool
    {
        return $this->allowChannels;
    }

    public function getAllowSubtitleAdmin(): bool
    {
        return $this->allowSubtitleAdmin;
    }

    public function getAllowSync(): bool
    {
        return $this->allowSync;
    }

    public function getAllowTuners(): bool
    {
        return $this->allowTuners;
    }

    public function getFilterAll(): string
    {
        return $this->filterAll;
    }

    public function getFilterMovies(): string
    {
        return $this->filterMovies;
    }

    public function getFilterMusic(): string
    {
        return $this->filterMusic;
    }

    public function getFilterPhotos(): string
    {
        return $this->filterPhotos;
    }

    public function getFilterTelevision(): string
    {
        return $this->filterTelevision;
    }

    /**
     * @return array<string, int|string> The "sharing_settings" body, with flags as 0 or 1.
     */
    public function toRequestBody(): array
    {
        return [
            'allowSync' => (int) $this->allowSync,
            'allowCameraUpload' => (int) $this->allowCameraUpload,
            'allowChannels' => (int) $this->allowChannels,
            'allowTuners' => (int) $this->allowTuners,
            'allowSubtitleAdmin' => (int) $this->allowSubtitleAdmin,
            'filterAll' => $this->filterAll,
            'filterMovies' => $this->filterMovies,
            'filterMusic' => $this->filterMusic,
            'filterPhotos' => $this->filterPhotos,
            'filterTelevision' => $this->filterTelevision,
        ];
    }

    /**
     * @return array<string, bool|string>
     */
    public function jsonSerialize(): array
    {
        return [
            'allowSync' => $this->allowSync,
            'allowCameraUpload' => $this->allowCameraUpload,
            'allowChannels' => $this->allowChannels,
            'allowTuners' => $this->allowTuners,
            'allowSubtitleAdmin' => $this->allowSubtitleAdmin,
            'filterAll' => $this->filterAll,
            'filterMovies' => $this->filterMovies,
            'filterMusic' => $this->filterMusic,
            'filterPhotos' => $this->filterPhotos,
            'filterTelevision' => $this->filterTelevision,
        ];
    }
}
