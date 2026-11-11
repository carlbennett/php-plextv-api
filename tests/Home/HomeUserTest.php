<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Home;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Home\HomeUser;
use \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class HomeUserTest extends ApiTestCase
{
    private const string PIN = '4821';

    public function testGetHomeUsersSendsTheDocumentedRequest(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/users.json'));
        HomeUser::getHomeUsers(self::TOKEN);
        $this->assertRequest('GET', '/api/v2/home/users');
    }

    public function testGetHomeUsersParsesAFullReply(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/users.json'));
        [$admin, $kid, $guest] = HomeUser::getHomeUsers(self::TOKEN);

        $this->assertSame(1001, $admin->getId());
        $this->assertSame('0123456789abcdef', $admin->getUuid());
        $this->assertSame('Alice', $admin->getTitle());
        $this->assertSame('alice', $admin->getUsername());
        $this->assertSame('alice@example.com', $admin->getEmail());
        $this->assertSame('https://plex.tv/users/0123456789abcdef/avatar?c=1', $admin->getThumb());
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isGuest());
        $this->assertFalse($admin->isRestricted());
        $this->assertTrue($admin->isProtected());
        $this->assertNull($admin->getRestrictionProfile());

        $this->assertNull($kid->getUsername());
        $this->assertNull($kid->getEmail());
        $this->assertTrue($kid->isRestricted());
        $this->assertSame('little_kid', $kid->getRestrictionProfile());
        $this->assertFalse($kid->isAdmin());

        $this->assertTrue($guest->isGuest());
        $this->assertNull($guest->getThumb());
        $this->assertFalse($guest->isProtected());
    }

    public function testGetHomeUsersAcceptsABareList(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/users-list.json'));
        $users = HomeUser::getHomeUsers(self::TOKEN);

        $this->assertCount(1, $users);
        $this->assertSame('Kid', $users[0]->getTitle());
        $this->assertTrue($users[0]->isRestricted());
        $this->assertFalse($users[0]->isProtected());
    }

    public function testGetHomeUsersWithoutUsersListThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"id":5001,"name":"Home"}');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Home users reply is not a JSON list');
        HomeUser::getHomeUsers(self::TOKEN);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredFieldProvider(): array
    {
        return ['id' => ['id'], 'uuid' => ['uuid'], 'title' => ['title']];
    }

    #[DataProvider('requiredFieldProvider')]
    public function testMissingRequiredFieldThrows(string $field): void
    {
        $data = ['id' => 1, 'uuid' => 'abc', 'title' => 'A'];
        unset($data[$field]);
        $this->transport->queue(200, 'application/json', (string) \json_encode(['users' => [$data]]));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage(\sprintf('HomeUser is missing its %s attribute', $field));
        HomeUser::getHomeUsers(self::TOKEN);
    }

    public function testJsonSerializeRoundTrips(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/users.json'));
        $json = (string) \json_encode(HomeUser::getHomeUsers(self::TOKEN), \JSON_THROW_ON_ERROR);
        $decoded = \json_decode($json, true, 8, \JSON_THROW_ON_ERROR);

        $this->assertIsArray($decoded);
        $this->assertSame('little_kid', $decoded[1]['restrictionProfile']);
        $this->assertStringNotContainsString('authToken', $json);
        $this->assertStringNotContainsString('accessToken', $json);
    }

    public function testSwitchUserWithPin(): void
    {
        $this->transport->queue(201, 'application/json', Fixture::read('home/switch.json'));
        $switched = HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb', self::PIN);

        $this->assertSame('switched-token-ABC', $switched->reveal());
        $this->assertRequest('POST', '/api/v2/home/users/bbbbbbbbbbbbbbbb/switch');

        $request = $this->transport->lastRequest();
        $this->assertSame(['pin' => self::PIN], $request['form']);
        $this->assertStringNotContainsString(self::PIN, $request['url']);
    }

    public function testSwitchUserWithoutPinSendsNoBody(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/switch.json'));
        HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb');

        $this->assertNull($this->transport->lastRequest()['form']);
    }

    public function testSwitchUserAcceptsAuthenticationToken(): void
    {
        $this->transport->queue(200, 'application/json', '{"id":1004,"authenticationToken":"switched-token-ABC"}');
        $this->assertSame('switched-token-ABC', HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb')->reveal());
    }

    public function testSwitchedTokenIsASecret(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('home/switch.json'));
        $switched = HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb', self::PIN);

        $dumps = SecretTest::dumps($switched);
        $this->assertStringNotContainsString('switched-token', $dumps);
        $this->assertStringNotContainsString(self::PIN, $dumps);
    }

    public function testSwitchUserWithoutTokenInReplyThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"id":1004,"uuid":"bbbbbbbbbbbbbbbb"}');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Home user switch reply is missing its authToken attribute');
        HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function refusedProvider(): array
    {
        return ['HTTP 401' => [401], 'HTTP 403' => [403]];
    }

    #[DataProvider('refusedProvider')]
    public function testWrongPinIsUnauthorizedAndNotRetried(int $code): void
    {
        $this->transport->queue($code, 'application/json', '{"errors":[{"code":1041,"message":"Invalid PIN"}]}');

        try
        {
            HomeUser::switchUser(self::TOKEN, 'bbbbbbbbbbbbbbbb', self::PIN);
            $this->fail('expected an exception');
        }
        catch (UnauthorizedException $e)
        {
            $this->assertSame($code, $e->getStatusCode());
            $this->assertCount(1, $this->transport->requests);
            foreach ([$e->getMessage(), (string) $e, $e->getTraceAsString()] as $text)
            {
                $this->assertStringNotContainsString(self::PIN, $text);
                $this->assertStringNotContainsString('secret-token', $text);
            }
        }
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function invalidArgumentProvider(): array
    {
        return [
            'PIN with a letter' => ['bbbbbbbbbbbbbbbb', '12a4'],
            'short PIN' => ['bbbbbbbbbbbbbbbb', '123'],
            'long PIN' => ['bbbbbbbbbbbbbbbb', '12345'],
            'PIN with newline' => ['bbbbbbbbbbbbbbbb', "1234\n"],
            'empty PIN' => ['bbbbbbbbbbbbbbbb', ''],
            'traversal uuid' => ['../users', null],
            'slash uuid' => ['a/b', null],
            'query uuid' => ['a?x=1', null],
            'NUL uuid' => ["a\0", null],
            'empty uuid' => ['', null],
            'encoded dots uuid' => ['%2e%2e', null],
            'fragment uuid' => ['a#b', null],
            'dot uuid' => ['.', null],
        ];
    }

    #[DataProvider('invalidArgumentProvider')]
    public function testInvalidArgumentsAreRejectedBeforeSending(string $uuid, ?string $pin): void
    {
        try
        {
            HomeUser::switchUser(self::TOKEN, $uuid, $pin);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertSame([], $this->transport->requests);
            if ($pin !== null && $pin !== '') $this->assertStringNotContainsString($pin, $e->getMessage() . $e->getTraceAsString());
        }
    }

    public function testRejectedTokenThrows(): void
    {
        $this->transport->queue(401, 'application/json', '{}');
        $this->expectException(PlexTvAPIException::class);
        HomeUser::getHomeUsers(self::TOKEN);
    }
}
