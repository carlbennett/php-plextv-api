<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Info;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Info\Feature;
use \CarlBennett\PlexTvAPI\Info\GeoIp;
use \CarlBennett\PlexTvAPI\Info\ReleaseChannel;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;

class InfoTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::$client_id = null; // public endpoints work without one
    }

    private function assertPublicRequest(string $path): void
    {
        $request = $this->transport->lastRequest();
        $this->assertSame('GET', $request['method']);
        $this->assertSame('https://plex.tv' . $path, $request['url']);
        $this->assertNull(self::header($request, 'X-Plex-Token'));
        $this->assertNull(self::header($request, 'X-Plex-Client-Identifier'));
        $this->assertSame('php-plextv-api', self::header($request, 'X-Plex-Product'));
    }

    public function testGeoIp(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('info/geoip.json'));
        $geo = GeoIp::get();

        $this->assertPublicRequest('/api/v2/geoip');
        $this->assertSame('US', $geo->getCode());
        $this->assertSame('United States', $geo->getCountry());
        $this->assertSame('NA', $geo->getContinentCode());
        $this->assertSame('Austin', $geo->getCity());
        $this->assertSame('America/Chicago', $geo->getTimeZone());
        $this->assertSame('78701', $geo->getPostalCode());
        $this->assertSame('Texas', $geo->getSubdivisions());
        $this->assertSame('30.2672, -97.7431', $geo->getCoordinates());
        $this->assertFalse($geo->isEuropeanUnionMember());
        $this->assertFalse($geo->isInPrivacyRestrictedCountry());
        $this->assertTrue($geo->isInPrivacyRestrictedRegion());
        $this->assertSame('America/Chicago', $geo->jsonSerialize()['timeZone']);
    }

    public function testGeoIpNeedsOnlyCode(): void
    {
        $this->transport->queue(200, 'application/json', '{"code":"DE","europeanUnionMember":true}');
        $geo = GeoIp::get();
        $this->assertSame('DE', $geo->getCode());
        $this->assertTrue($geo->isEuropeanUnionMember());
        $this->assertNull($geo->getCity());
    }

    public function testGeoIpWithoutCodeThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"country":"Nowhere"}');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('GeoIp is missing its code attribute');
        GeoIp::get();
    }

    public function testFeatures(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('info/features.json'));
        $features = Feature::getFeatures();

        $this->assertPublicRequest('/api/v2/features');
        $this->assertSame(['webhooks', 'camera_upload', 'no-uuid'], \array_map(fn (Feature $f): string => $f->getId(), $features));
        $this->assertSame('6f82ca43-6117-4e55-ae0e-5ea3b3e99a96', $features[0]->getUuid());
        $this->assertSame('', $features[2]->getUuid());
        $this->assertSame(['id' => 'webhooks', 'uuid' => '6f82ca43-6117-4e55-ae0e-5ea3b3e99a96'], $features[0]->jsonSerialize());
    }

    public function testReleaseChannelsAreSortedByName(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('info/release_channels.json'));
        $channels = ReleaseChannel::getReleaseChannels();

        $this->assertPublicRequest('/api/v2/release_channels');
        $this->assertSame(['Alpha', 'Beta', 'Public'], \array_map(fn (ReleaseChannel $c): string => $c->getName(), $channels));
        $this->assertSame(16, $channels[2]->getId());
        $this->assertTrue($channels[2]->isPublic());
        $this->assertFalse($channels[0]->isPublic());
        $this->assertSame(['name' => 'Beta', 'id' => 8, 'public' => false], $channels[1]->jsonSerialize());
    }

    public function testReleaseChannelsListReplyThrows(): void
    {
        $this->transport->queue(200, 'application/json', '[{"id":1}]');
        $this->expectException(UnexpectedResponseException::class);
        ReleaseChannel::getReleaseChannels();
    }

    public function testClientIdIsSentWhenSet(): void
    {
        Config::$client_id = 'test-client-id';
        $this->transport->queue(200, 'application/json', '[]');
        Feature::getFeatures();
        $this->assertSame('test-client-id', self::header($this->transport->lastRequest(), 'X-Plex-Client-Identifier'));
    }
}
