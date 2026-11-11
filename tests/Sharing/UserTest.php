<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Sharing;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Sharing\User;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;

class UserTest extends ApiTestCase
{
    public function testGetUsersParsesUsersAndServers(): void
    {
        $this->transport->queue(200, 'application/xml; charset=utf-8', Fixture::read('sharing/users.xml'));
        $users = User::getUsers('secret-token');

        $this->assertCount(2, $users);
        [$alice, $bob] = $users;

        $this->assertSame(1001, $alice->getId());
        $this->assertSame('Alice', $alice->getTitle());
        $this->assertSame('alice@example.com', $alice->getEmail());
        $this->assertTrue($alice->getProtected());
        $this->assertTrue($alice->getAllowSync());
        $this->assertFalse($alice->getAllowTuners());
        $this->assertNull($alice->getRecommendationsPlaylistId());
        $this->assertCount(2, $alice->getServers());
        $office = $alice->getServers()[1];
        $this->assertSame('Office', $office->getName());
        $this->assertSame(2002, $office->getId());
        $this->assertSame(3002, $office->getServerId());
        $this->assertSame('0f1e2d3c4b5a6978', $office->getMachineIdentifier());
        $this->assertSame(1, $office->getNumLibraries());
        $this->assertFalse($office->hasAllLibraries());
        $this->assertFalse($office->isOwned());
        $this->assertTrue($office->isPending());
        $this->assertSame('2026-01-02T00:00:00+00:00', $office->getLastSeenAt()?->format(\DATE_ATOM));
        $this->assertTrue($alice->getServers()[0]->hasAllLibraries());
        $this->assertTrue($alice->getServers()[0]->isOwned());

        $this->assertSame(1002, $bob->getId());
        $this->assertNull($bob->getEmail());
        $this->assertSame(42, $bob->getRecommendationsPlaylistId());
        $this->assertSame('label=kids', $bob->getFilterMovies());
        $this->assertTrue($bob->getRestricted());
        $this->assertCount(1, $bob->getServers());
    }

    public function testGetUsersSendsTokenInHeader(): void
    {
        $this->transport->queue(200, 'application/xml; charset=utf-8', Fixture::read('sharing/users.xml'));
        User::getUsers('secret-token');

        $this->assertRequest('GET', '/api/users', ['X-Plex-Language' => 'en'], 'secret-token');
        $this->assertSame('application/xml', self::header($this->transport->lastRequest(), 'Accept'));
    }

    public function testJsonSerializeIncludesServers(): void
    {
        $this->transport->queue(200, 'application/xml; charset=utf-8', Fixture::read('sharing/users.xml'));
        $json = \json_decode(\json_encode(User::getUsers('secret-token')[0], \JSON_THROW_ON_ERROR), true);

        $this->assertSame(1001, $json['id']);
        $this->assertSame('Living Room', $json['servers'][0]['name']);
        $this->assertSame('2026-01-01T00:00:00+00:00', $json['servers'][0]['lastSeenAt']);
        $this->assertTrue($json['servers'][0]['owned']);
        $this->assertTrue($json['servers'][1]['pending']);
    }

    public function testGetUsersWithTruncatedXmlThrows(): void
    {
        $xml = Fixture::read('sharing/users.xml');
        $this->transport->queue(200, 'application/xml; charset=utf-8', \substr($xml, 0, (int) (\strlen($xml) / 2)));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('GET /api/users: malformed XML response');
        User::getUsers('secret-token');
    }

    public function testGetUsersUnauthorizedThrows(): void
    {
        $this->transport->queue(401, 'text/html', 'Unauthorized');
        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('GET /api/users: unexpected HTTP response code: 401');
        User::getUsers('secret-token');
    }

    public function testGetUsersWithoutCharsetInContentType(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/users.xml'));
        $this->assertCount(2, User::getUsers('secret-token'));
    }

    public function testGetUsersKeepsUsersWithoutServers(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('sharing/users-without-servers.xml'));
        $users = User::getUsers('secret-token');

        $this->assertSame([1001, 1002, 1003], \array_map(fn (User $user) => $user->getId(), $users));
        $this->assertSame([], $users[0]->getServers());
        $this->assertCount(1, $users[1]->getServers(), 'a Server outside any User must not be attached to the previous user');
        $this->assertSame([], $users[2]->getServers());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function brokenAttributeProvider(): array
    {
        return [
            'Server missing machineIdentifier' => ['machineIdentifier="fedcba9876543210" ', '', 'Server is missing its machineIdentifier attribute'],
            'Server with bad lastSeenAt' => ['lastSeenAt="1767225600" ', 'lastSeenAt="soon" ', 'Server has an invalid date lastSeenAt attribute'],
            'Server with non-numeric id' => ['id="2001" ', 'id="abc" ', 'Server has a non-numeric id attribute'],
            'User missing title' => ['title="Alice" ', '', 'User is missing its title attribute'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('brokenAttributeProvider')]
    public function testGetUsersWithBrokenAttributeThrows(string $search, string $replace, string $message): void
    {
        $xml = Fixture::read('sharing/users.xml');
        $broken = \preg_replace('/' . \preg_quote($search, '/') . '/', $replace, $xml, 1);
        $this->assertIsString($broken);
        $this->assertNotSame($xml, $broken);
        $this->transport->queue(200, 'application/xml', $broken);

        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage($message);
        User::getUsers('secret-token');
    }

    public function testGetUsersRejectsDoctype(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('xml/external-entity.xml'));

        try
        {
            User::getUsers('secret-token');
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertStringContainsString('must not have a DOCTYPE', $e->getMessage());
            $hostname = \trim((string) @\file_get_contents('/etc/hostname'));
            if ($hostname !== '') $this->assertStringNotContainsString($hostname, (string) $e);
        }
    }

    public function testGetUsersRejectsEntityExpansion(): void
    {
        $this->transport->queue(200, 'application/xml', Fixture::read('xml/billion-laughs.xml'));
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('must not have a DOCTYPE');
        User::getUsers('secret-token');
    }

    public function testGetUsersRejectsJson(): void
    {
        $this->transport->queue(200, 'application/json', '[]');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('unexpected MIME-type returned: application/json');
        User::getUsers('secret-token');
    }

    public function testGetUsersRequiresClientId(): void
    {
        \CarlBennett\PlexTvAPI\Config::$client_id = null;
        try
        {
            User::getUsers('secret-token');
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringContainsString('Config::$client_id must be set', $e->getMessage());
            $this->assertSame([], $this->transport->requests);
        }
    }
}
