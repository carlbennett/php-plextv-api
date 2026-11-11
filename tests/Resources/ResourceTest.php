<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Resources;

use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Resources\Connection;
use \CarlBennett\PlexTvAPI\Resources\Resource;
use \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class ResourceTest extends ApiTestCase
{
    /**
     * @return list<Resource>
     */
    private function getResources(): array
    {
        $this->transport->queue(200, 'application/json', Fixture::read('resources/resources.json'));
        return Resource::getResources(self::TOKEN);
    }

    public function testGetResourcesSendsTheDocumentedRequest(): void
    {
        $this->getResources();
        $this->assertRequest('GET', '/api/v2/resources', ['includeHttps' => '1', 'includeRelay' => '1', 'includeIPv6' => '1']);
    }

    public function testGetResourcesParsesAFullReply(): void
    {
        [$server, $phone, $shared] = $this->getResources();

        $this->assertSame('Living Room', $server->getName());
        $this->assertSame('fedcba9876543210fedcba9876543210fedcba98', $server->getClientIdentifier());
        $this->assertSame('Plex Media Server', $server->getProduct());
        $this->assertSame('1.43.5.10000-abcdef012', $server->getProductVersion());
        $this->assertSame('Linux', $server->getPlatform());
        $this->assertSame('6.8.0', $server->getPlatformVersion());
        $this->assertSame('PC', $server->getDevice());
        $this->assertSame(['server'], $server->getProvides());
        $this->assertTrue($server->provides('server'));
        $this->assertTrue($server->isOwned());
        $this->assertFalse($server->isHome());
        $this->assertTrue($server->isPresent());
        $this->assertFalse($server->isHttpsRequired());
        $this->assertTrue($server->isRelayAllowed());
        $this->assertSame('203.0.113.10', $server->getPublicAddress());
        $this->assertTrue($server->publicAddressMatches());
        $this->assertNull($server->getOwnerId());
        $this->assertNull($server->getSourceTitle());
        $this->assertSame(self::TOKEN, $server->getAccessToken()?->reveal());
        $this->assertSame('2020-01-01T00:00:00+00:00', $server->getCreatedAt()?->format(\DATE_ATOM));
        $this->assertSame('2026-11-10T12:00:00+00:00', $server->getLastSeenAt()?->format(\DATE_ATOM));

        $this->assertSame(['client', 'player', 'pubsub-player'], $phone->getProvides());
        $this->assertFalse($phone->provides('server'));
        $this->assertNull($phone->getAccessToken());
        $this->assertNull($phone->getBestConnection());
        $this->assertNull($phone->getProductVersion());

        $this->assertSame(2002, $shared->getOwnerId());
        $this->assertSame('bob', $shared->getSourceTitle());
        $this->assertFalse($shared->isOwned());
    }

    public function testUnsafeAndMalformedConnectionsAreLeftOut(): void
    {
        $server = $this->getResources()[0];
        $uris = \array_map(fn (Connection $c): string => $c->getUri(), $server->getConnections());

        $this->assertSame([
            'https://203-0-113-10.0123456789abcdef.plex.direct:32400',
            'https://192-168-1-10.0123456789abcdef.plex.direct:32400',
            'http://192.168.1.10:32400',
            'https://198-51-100-1.0123456789abcdef.plex.direct:8443',
            'https://2001-db8--10.0123456789abcdef.plex.direct:32400',
        ], $uris);

        $local = $server->getConnections()[1];
        $this->assertSame('https', $local->getProtocol());
        $this->assertSame('192.168.1.10', $local->getAddress());
        $this->assertSame(32400, $local->getPort());
        $this->assertTrue($local->isLocal());
        $this->assertFalse($local->isRelay());
        $this->assertFalse($local->isIPv6());
        $this->assertTrue($server->getConnections()[3]->isRelay());
        $this->assertTrue($server->getConnections()[4]->isIPv6());
    }

    public function testGetServersReturnsOnlyServers(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('resources/resources.json'));
        $names = \array_map(fn (Resource $r): string => $r->getName(), Resource::getServers(self::TOKEN));
        $this->assertSame(['Living Room', "Friend's Server"], $names);
    }

    public function testMinimalResource(): void
    {
        $resource = new Resource(['name' => 'Thing', 'clientIdentifier' => 'abc']);
        $this->assertSame([], $resource->getConnections());
        $this->assertSame([], $resource->getProvides());
        $this->assertNull($resource->getAccessToken());
        $this->assertNull($resource->getCreatedAt());
        $this->assertFalse($resource->isOwned());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredFieldProvider(): array
    {
        return ['name' => ['name'], 'clientIdentifier' => ['clientIdentifier']];
    }

    #[DataProvider('requiredFieldProvider')]
    public function testMissingRequiredFieldThrows(string $field): void
    {
        $data = ['name' => 'Thing', 'clientIdentifier' => 'abc', 'accessToken' => self::TOKEN];
        unset($data[$field]);
        $this->transport->queue(200, 'application/json', (string) \json_encode([$data]));

        try
        {
            Resource::getResources(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertSame(\sprintf('Resource is missing its %s attribute', $field), $e->getMessage());
        }
    }

    public function testObjectReplyThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"name":"x"}');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Resources reply is not a JSON list');
        Resource::getResources(self::TOKEN);
    }

    public function testRejectedTokenThrows(): void
    {
        $this->transport->queue(401, 'application/json', '{}');
        $this->expectException(UnauthorizedException::class);
        Resource::getResources(self::TOKEN);
    }

    public function testAccessTokenNeverLeaks(): void
    {
        $resources = $this->getResources();
        $json = (string) \json_encode($resources, \JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('accessToken', $json);
        $this->assertStringNotContainsString(self::TOKEN, $json);
        $this->assertStringNotContainsString(self::TOKEN, SecretTest::dumps($resources));
        $this->assertStringContainsString('[redacted]', \print_r($resources[0], true));
    }

    public function testCannotBeSerialized(): void
    {
        $server = $this->getResources()[0];
        $this->expectException(\LogicException::class);
        \serialize($server);
    }

    public function testJsonSerializeRoundTrips(): void
    {
        $server = $this->getResources()[0];
        $decoded = \json_decode((string) \json_encode($server), true, 8, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        $this->assertSame('Living Room', $decoded['name']);
        $this->assertSame('2020-01-01T00:00:00+00:00', $decoded['createdAt']);
        $this->assertSame(['protocol' => 'https', 'address' => '203.0.113.10', 'port' => 32400,
            'uri' => 'https://203-0-113-10.0123456789abcdef.plex.direct:32400', 'local' => false, 'relay' => false, 'IPv6' => false],
            $decoded['connections'][0]);
    }

    /**
     * @param list<array{0: string, 1?: bool, 2?: bool, 3?: bool}> $connections URI, then local, relay, IPv6.
     * @param array<string, mixed> $resource
     */
    private static function resource(array $connections, array $resource = []): Resource
    {
        $data = [];
        foreach ($connections as $connection)
        {
            $uri = $connection[0];
            $data[] = [
                'protocol' => (string) \parse_url($uri, \PHP_URL_SCHEME),
                'address' => (string) \parse_url($uri, \PHP_URL_HOST),
                'port' => 32400,
                'uri' => $uri,
                'local' => $connection[1] ?? false,
                'relay' => $connection[2] ?? false,
                'IPv6' => $connection[3] ?? false,
            ];
        }

        return new Resource($resource + ['name' => 'Server', 'clientIdentifier' => 'abc', 'relay' => true, 'connections' => $data]);
    }

    /**
     * @return array<string, array{list<array{0: string, 1?: bool, 2?: bool, 3?: bool}>, array<string, mixed>, bool, bool, list<string>}>
     */
    public static function preferenceProvider(): array
    {
        $remote = ['https://remote'];
        $local = ['https://local', true];
        $relay = ['https://relay', false, true];
        $http = ['http://plain'];
        $v6 = ['https://v6', false, false, true];

        return [
            'empty' => [[], [], false, true, []],
            'direct before relay' => [[$relay, $remote], [], false, true, ['https://remote', 'https://relay']],
            'remote before local when addresses differ' => [[$local, $remote], [], false, true, ['https://remote', 'https://local']],
            'local before remote when addresses match' => [[$remote, $local], ['publicAddressMatches' => true], false, true, ['https://local', 'https://remote']],
            'https before http' => [[$http, $remote], [], true, true, ['https://remote', 'http://plain']],
            'IPv4 before IPv6' => [[$v6, $remote], [], false, true, ['https://remote', 'https://v6']],
            'listed order breaks ties' => [[['https://b'], ['https://a']], [], false, true, ['https://b', 'https://a']],
            'http left out by default' => [[$http], [], false, true, []],
            'http allowed when insecure' => [[$http], [], true, true, ['http://plain']],
            'http left out when https required' => [[$http, $remote], ['httpsRequired' => true], true, true, ['https://remote']],
            'relay left out when not allowed by caller' => [[$relay], [], false, false, []],
            'relay left out when not allowed by resource' => [[$relay, $remote], ['relay' => false], false, true, ['https://remote']],
            'relay https before insecure direct' => [[$http, $relay], [], true, true, ['http://plain', 'https://relay']],
        ];
    }

    /**
     * @param list<array{0: string, 1?: bool, 2?: bool, 3?: bool}> $connections
     * @param array<string, mixed> $resource
     * @param list<string> $expected
     */
    #[DataProvider('preferenceProvider')]
    public function testConnectionPreference(array $connections, array $resource, bool $allowInsecure, bool $allowRelay, array $expected): void
    {
        $subject = self::resource($connections, $resource);
        $ordered = $subject->getConnectionsByPreference($allowInsecure, $allowRelay);

        $this->assertSame($expected, \array_map(fn (Connection $c): string => $c->getUri(), $ordered));
        $this->assertSame($expected[0] ?? null, $subject->getBestConnection($allowInsecure, $allowRelay)?->getUri());
    }

    public function testBestConnectionOfTheFixture(): void
    {
        [$server, , $shared] = $this->getResources();

        $this->assertSame('https://192-168-1-10.0123456789abcdef.plex.direct:32400', $server->getBestConnection()?->getUri());
        $this->assertSame([
            'https://192-168-1-10.0123456789abcdef.plex.direct:32400',
            'https://2001-db8--10.0123456789abcdef.plex.direct:32400',
            'https://203-0-113-10.0123456789abcdef.plex.direct:32400',
            'https://198-51-100-1.0123456789abcdef.plex.direct:8443',
        ], \array_map(fn (Connection $c): string => $c->getUri(), $server->getConnectionsByPreference()));
        $this->assertCount(3, $server->getConnectionsByPreference(allowRelay: false));
        $this->assertNull($shared->getBestConnection(), 'an http-only server has no secure connection');
        $this->assertNull($shared->getBestConnection(allowInsecure: true), 'the server requires https');
    }

    public function testBestConnectionMakesNoRequest(): void
    {
        $server = $this->getResources()[0];
        $count = \count($this->transport->requests);
        $server->getBestConnection();
        $server->getConnectionsByPreference(true, true);
        $this->assertCount($count, $this->transport->requests);
    }

    public function testHttpOnlyResourceAllowsInsecureWhenNotRequired(): void
    {
        $resource = self::resource([['http://plain']]);
        $this->assertNull($resource->getBestConnection());
        $this->assertSame('http://plain', $resource->getBestConnection(allowInsecure: true)?->getUri());
    }

    /**
     * @return array<string, array{bool, list<string>}>
     */
    public static function fullOrderingProvider(): array
    {
        return [
            'remote preferred' => [false, ['https://remote', 'https://remote-v6', 'http://remote-plain', 'https://local', 'https://local-v6', 'http://local-plain', 'https://relay']],
            'local preferred' => [true, ['https://local', 'https://local-v6', 'http://local-plain', 'https://remote', 'https://remote-v6', 'http://remote-plain', 'https://relay']],
        ];
    }

    /**
     * All five ordering rules applied at once: relay last, then locality, then https, then IPv4, then listed order.
     *
     * @param list<string> $expected
     */
    #[DataProvider('fullOrderingProvider')]
    public function testAllOrderingRulesTogether(bool $publicAddressMatches, array $expected): void
    {
        $resource = self::resource([
            ['http://remote-plain'],
            ['https://relay', false, true],
            ['https://local-v6', true, false, true],
            ['https://remote-v6', false, false, true],
            ['http://local-plain', true],
            ['https://local', true],
            ['https://remote'],
        ], ['publicAddressMatches' => $publicAddressMatches]);

        $this->assertSame($expected, \array_map(fn (Connection $c): string => $c->getUri(), $resource->getConnectionsByPreference(allowInsecure: true)));

        $secure = \array_values(\array_filter($expected, fn (string $uri): bool => \str_starts_with($uri, 'https:')));
        $this->assertSame($secure, \array_map(fn (Connection $c): string => $c->getUri(), $resource->getConnectionsByPreference()));
        $this->assertSame($expected[0], $resource->getBestConnection()?->getUri());

        // the order is stable across calls
        $this->assertEquals($resource->getConnectionsByPreference(), $resource->getConnectionsByPreference());
    }

    public function testOnlyRelayLeftWhenRelayIsTheOnlySecureConnection(): void
    {
        $resource = self::resource([['http://plain', true], ['https://relay', false, true]]);
        $this->assertSame('https://relay', $resource->getBestConnection()?->getUri());
        $this->assertNull($resource->getBestConnection(allowRelay: false));
        $this->assertSame('http://plain', $resource->getBestConnection(allowInsecure: true, allowRelay: false)?->getUri());
    }

    /**
     * @return array<string, array{array<string, mixed>, ?string}> Fields to change in a valid connection, and the
     *     URI kept, or null if the connection must be left out.
     */
    public static function connectionProvider(): array
    {
        return [
            'valid' => [[], 'https://h.example:32400'],
            'upper-case URI scheme' => [['uri' => 'HTTPS://h.example:32400'], 'HTTPS://h.example:32400'],
            'upper-case protocol' => [['protocol' => 'HTTPS'], 'https://h.example:32400'],
            'IPv6 literal' => [['uri' => 'https://[2001:db8::1]:32400'], 'https://[2001:db8::1]:32400'],
            'port as a numeric string' => [['port' => '32400'], 'https://h.example:32400'],
            'lowest port' => [['port' => 1], 'https://h.example:32400'],
            'highest port' => [['port' => 65535], 'https://h.example:32400'],
            'port zero' => [['port' => 0], null],
            'port too high' => [['port' => 65536], null],
            'protocol disagrees with scheme' => [['protocol' => 'http'], null],
            'user info' => [['uri' => 'https://user@h.example:32400'], null],
            'user and password' => [['uri' => 'https://user:pass@h.example:32400'], null],
            'javascript' => [['uri' => 'javascript://h.example/%0aalert(1)'], null],
            'file' => [['uri' => 'file:///etc/passwd', 'protocol' => 'file'], null],
            'no host' => [['uri' => 'https:///x'], null],
            'space' => [['uri' => 'https://h.example/ x'], null],
            'newline' => [['uri' => "https://h.example\n"], null],
            'empty address' => [['address' => ''], null],
            'missing uri' => [['uri' => null], null],
            'non-boolean local' => [['local' => 'yes'], null],
            'non-boolean relay' => [['relay' => 2], null],
        ];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('connectionProvider')]
    public function testConnectionValidation(array $changes, ?string $expected): void
    {
        $connection = \array_filter($changes + [
            'protocol' => 'https',
            'address' => 'h.example',
            'port' => 32400,
            'uri' => 'https://h.example:32400',
            'local' => false,
            'relay' => false,
            'IPv6' => false,
        ], fn (mixed $value): bool => $value !== null);

        $resource = new Resource(['name' => 'Server', 'clientIdentifier' => 'abc', 'connections' => [$connection]]);
        $this->assertSame($expected, ($resource->getConnections()[0] ?? null)?->getUri());
        if ($expected !== null)
            $this->assertSame('https', $resource->getConnections()[0]->getProtocol());
    }
}
