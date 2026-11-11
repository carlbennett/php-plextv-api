<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Info;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Internal\Reply;

/**
 * Where Plex.tv places the caller's public IP address, and the privacy rules that apply there.
 */
final readonly class GeoIp implements \JsonSerializable
{
    private ?string $city;
    private string $code;
    private ?string $continentCode;
    private ?string $coordinates;
    private ?string $country;
    private bool $europeanUnionMember;
    private bool $privacyRestrictedCountry;
    private bool $privacyRestrictedRegion;
    private ?string $postalCode;
    private ?string $subdivisions;
    private ?string $timeZone;

    /**
     * @param array<mixed> $data The geoip object from Plex.tv, with snake_case or camelCase field names.
     * @throws UnexpectedResponseException if code is missing, or a field has the wrong type.
     */
    public function __construct(#[\SensitiveParameter] array $data)
    {
        $attributes = new Attributes($data, 'GeoIp');
        $text = fn (string $snake, string $camel): ?string => $attributes->nullableString($snake) ?? $attributes->nullableString($camel);
        $flag = fn (string $snake, string $camel): bool => $attributes->bool($snake) || $attributes->bool($camel);

        $this->city = $attributes->nullableString('city');
        $this->code = $attributes->nonEmptyString('code');
        $this->continentCode = $text('continent_code', 'continentCode');
        $this->coordinates = $attributes->nullableString('coordinates');
        $this->country = $attributes->nullableString('country');
        $this->europeanUnionMember = $flag('european_union_member', 'europeanUnionMember');
        $this->privacyRestrictedCountry = $flag('in_privacy_restricted_country', 'inPrivacyRestrictedCountry');
        $this->privacyRestrictedRegion = $flag('in_privacy_restricted_region', 'inPrivacyRestrictedRegion');
        $this->postalCode = $text('postal_code', 'postalCode');
        $this->subdivisions = $attributes->nullableString('subdivisions');
        $this->timeZone = $text('time_zone', 'timeZone');
    }

    /**
     * Gets the location of the caller's public IP address. This connects to the Plex.tv API; no token is needed.
     *
     * GET /api/v2/geoip
     *
     * @throws PlexTvAPIException if the request fails or the reply is not a location.
     */
    public static function get(): self
    {
        $json = PlexRequest::json('GET', '/api/v2/geoip', null, [], null, [200], [], false);
        return new self(Reply::object($json, 'GeoIp reply'));
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    /**
     * @return string The two-letter country code, such as "US".
     */
    public function getCode(): string
    {
        return $this->code;
    }

    public function getContinentCode(): ?string
    {
        return $this->continentCode;
    }

    /**
     * @return ?string Latitude and longitude as Plex.tv sends them, such as "30.2672, -97.7431".
     */
    public function getCoordinates(): ?string
    {
        return $this->coordinates;
    }

    /**
     * @return ?string The country's name.
     */
    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    /**
     * @return ?string The region, such as a state or province.
     */
    public function getSubdivisions(): ?string
    {
        return $this->subdivisions;
    }

    /**
     * @return ?string The IANA time zone, such as "America/Chicago".
     */
    public function getTimeZone(): ?string
    {
        return $this->timeZone;
    }

    public function isEuropeanUnionMember(): bool
    {
        return $this->europeanUnionMember;
    }

    public function isInPrivacyRestrictedCountry(): bool
    {
        return $this->privacyRestrictedCountry;
    }

    public function isInPrivacyRestrictedRegion(): bool
    {
        return $this->privacyRestrictedRegion;
    }

    /**
     * @return array<string, bool|string|null>
     */
    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code,
            'country' => $this->country,
            'continentCode' => $this->continentCode,
            'city' => $this->city,
            'timeZone' => $this->timeZone,
            'postalCode' => $this->postalCode,
            'subdivisions' => $this->subdivisions,
            'coordinates' => $this->coordinates,
            'europeanUnionMember' => $this->europeanUnionMember,
            'inPrivacyRestrictedCountry' => $this->privacyRestrictedCountry,
            'inPrivacyRestrictedRegion' => $this->privacyRestrictedRegion,
        ];
    }
}
