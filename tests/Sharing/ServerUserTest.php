<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Sharing\ServerUser;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;

class ServerUserTest extends ApiTestCase
{
    public function testGetServerUsers(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('sharing/server-users.json'));
        [$bob, $minimal] = ServerUser::getServerUsers(self::TOKEN);

        $this->assertRequest('GET', '/api/v2/server/users');
        $this->assertSame(1002, $bob->getId());
        $this->assertSame('fedcba9876543210', $bob->getUuid());
        $this->assertSame('bob', $bob->getUsername());
        $this->assertSame('bob', $bob->getTitle());
        $this->assertSame('bob@example.com', $bob->getEmail());
        $this->assertSame('https://plex.tv/users/fedcba9876543210/avatar', $bob->getThumb());

        $this->assertSame(1005, $minimal->getId());
        $this->assertNull($minimal->getUuid());
        $this->assertNull($minimal->getEmail());

        $this->assertStringNotContainsString(self::TOKEN, (string) \json_encode([$bob, $minimal]));
        $this->assertStringNotContainsString(self::TOKEN, \var_export([$bob, $minimal], true));
    }

    public function testAcceptsABareList(): void
    {
        $this->transport->queue(200, 'application/json', '[{"id":7}]');
        $this->assertSame(7, ServerUser::getServerUsers(self::TOKEN)[0]->getId());
    }

    public function testMissingIdThrows(): void
    {
        $this->transport->queue(200, 'application/json', '[{"username":"x"}]');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('ServerUser is missing its id attribute');
        ServerUser::getServerUsers(self::TOKEN);
    }

    public function testUserTokenIsUnauthorized(): void
    {
        $this->transport->queue(401, 'application/json', '{}');
        $this->expectException(UnauthorizedException::class);
        ServerUser::getServerUsers(self::TOKEN);
    }
}
