<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Devices;

use \CarlBennett\PlexTvAPI\Devices\Device;
use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class DeviceTest extends ApiTestCase
{
    public function testGetDevices(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('devices/devices.json'));
        [$server, $phone] = Device::getDevices(self::TOKEN);

        $this->assertRequest('GET', '/api/v2/devices');
        $this->assertSame(3001, $server->getId());
        $this->assertSame('Living Room', $server->getName());
        $this->assertSame('fedcba9876543210fedcba9876543210fedcba98', $server->getClientIdentifier());
        $this->assertSame('Plex Media Server', $server->getProduct());
        $this->assertSame('1.43.5.10000-abcdef012', $server->getProductVersion());
        $this->assertSame('Linux', $server->getPlatform());
        $this->assertSame('6.8.0', $server->getPlatformVersion());
        $this->assertSame('PC', $server->getDevice());
        $this->assertSame(['server'], $server->getProvides());
        $this->assertSame('203.0.113.10', $server->getPublicAddress());
        $this->assertSame('2020-01-01T00:00:00+00:00', $server->getCreatedAt()?->format(\DATE_ATOM));
        $this->assertSame('2026-01-01T00:00:00+00:00', $server->getLastSeenAt()?->format(\DATE_ATOM));

        $this->assertSame(3002, $phone->getId());
        $this->assertSame('', $phone->getName());
        $this->assertSame([], $phone->getProvides());
        $this->assertNull($phone->getLastSeenAt());
    }

    public function testDeviceTokenIsNeverStored(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('devices/devices.json'));
        $devices = Device::getDevices(self::TOKEN);

        $json = (string) \json_encode($devices, \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('"token"', $json);
        $this->assertStringNotContainsString(self::TOKEN, SecretTest::dumps($devices));
        $this->assertSame('2026-01-01T00:00:00+00:00', \json_decode($json, true, 8, \JSON_THROW_ON_ERROR)[0]['lastSeenAt']);
    }

    public function testAcceptsADevicesObject(): void
    {
        $this->transport->queue(200, 'application/json', '{"devices":[{"id":1,"clientIdentifier":"a"}]}');
        $this->assertSame(1, Device::getDevices(self::TOKEN)[0]->getId());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredFieldProvider(): array
    {
        return ['id' => ['id'], 'clientIdentifier' => ['clientIdentifier']];
    }

    #[DataProvider('requiredFieldProvider')]
    public function testMissingRequiredFieldThrows(string $field): void
    {
        $data = ['id' => 1, 'clientIdentifier' => 'a'];
        unset($data[$field]);
        $this->transport->queue(200, 'application/json', (string) \json_encode([$data]));
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage(\sprintf('Device is missing its %s attribute', $field));
        Device::getDevices(self::TOKEN);
    }

    public function testDelete(): void
    {
        $this->transport->queue(204);
        Device::delete(self::TOKEN, 3002);
        $this->assertRequest('DELETE', '/api/v2/devices/3002');
    }

    public function testDeleteMissingDeviceIsNotFound(): void
    {
        $this->transport->queue(404, 'application/json', '{}');
        $this->expectException(NotFoundException::class);
        Device::delete(self::TOKEN, 9999);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function badIdProvider(): array
    {
        return ['zero' => [0], 'negative' => [-1]];
    }

    #[DataProvider('badIdProvider')]
    public function testDeleteRejectsBadIdsBeforeSending(int $id): void
    {
        try
        {
            Device::delete(self::TOKEN, $id);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }
}
