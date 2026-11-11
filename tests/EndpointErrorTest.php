<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Account\Account;
use \CarlBennett\PlexTvAPI\Account\PrivacySettings;
use \CarlBennett\PlexTvAPI\Account\Webhooks;
use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Devices\Device;
use \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException;
use \CarlBennett\PlexTvAPI\Exceptions\GoneException;
use \CarlBennett\PlexTvAPI\Exceptions\HttpException;
use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\RateLimitedException;
use \CarlBennett\PlexTvAPI\Exceptions\TransportException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Home\HomeUser;
use \CarlBennett\PlexTvAPI\Info\Feature;
use \CarlBennett\PlexTvAPI\Info\GeoIp;
use \CarlBennett\PlexTvAPI\Info\ReleaseChannel;
use \CarlBennett\PlexTvAPI\Resources\Resource;
use \CarlBennett\PlexTvAPI\Server\ClaimToken;
use \CarlBennett\PlexTvAPI\Sharing\LibrarySection;
use \CarlBennett\PlexTvAPI\Sharing\ServerUser;
use \CarlBennett\PlexTvAPI\Sharing\SharedServer;
use \CarlBennett\PlexTvAPI\Sharing\User;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs every public method that talks to Plex.tv against each kind of failed or malformed reply, and checks that it
 * throws the documented exception with a message that names only the method and path template.
 */
class EndpointErrorTest extends ApiTestCase
{
    /** Plex.tv replies parsed as JSON, as XML, or not parsed at all. */
    private const string JSON = 'json';
    private const string XML = 'xml';
    private const string NONE = 'none';

    /**
     * @return array<string, array{\Closure(string): mixed, string}> The call, and how its reply is parsed.
     */
    public static function endpointProvider(): array
    {
        return [
            'Account\Account::get' => [fn (#[\SensitiveParameter] string $t) => Account::get($t), self::JSON],
            'Account\PrivacySettings::get' => [fn (#[\SensitiveParameter] string $t) => PrivacySettings::get($t), self::JSON],
            'Account\PrivacySettings::update' => [fn (#[\SensitiveParameter] string $t) => PrivacySettings::update($t, true), self::NONE],
            'Account\Webhooks::get' => [fn (#[\SensitiveParameter] string $t) => Webhooks::get($t), self::JSON],
            'Account\Webhooks::set' => [fn (#[\SensitiveParameter] string $t) => Webhooks::set($t, ['https://hooks.example/a']), self::NONE],
            'Account\Webhooks::add' => [fn (#[\SensitiveParameter] string $t) => Webhooks::add($t, 'https://hooks.example/a'), self::JSON],
            'Account\Webhooks::remove' => [fn (#[\SensitiveParameter] string $t) => Webhooks::remove($t, 'https://hooks.example/a'), self::JSON],
            'Auth::createPin' => [fn () => Auth::createPin(), self::JSON],
            'Auth::checkPin' => [fn () => Auth::checkPin(1, 'abcdef'), self::JSON],
            'Auth::verifyUserAccessToken' => [fn (#[\SensitiveParameter] string $t) => Auth::verifyUserAccessToken($t), self::NONE],
            'Devices\Device::getDevices' => [fn (#[\SensitiveParameter] string $t) => Device::getDevices($t), self::JSON],
            'Devices\Device::delete' => [fn (#[\SensitiveParameter] string $t) => Device::delete($t, 7), self::NONE],
            'Home\HomeUser::getHomeUsers' => [fn (#[\SensitiveParameter] string $t) => HomeUser::getHomeUsers($t), self::JSON],
            'Home\HomeUser::switchUser' => [fn (#[\SensitiveParameter] string $t) => HomeUser::switchUser($t, 'bbbbbbbbbbbbbbbb', '4821'), self::JSON],
            'Info\Feature::getFeatures' => [fn () => Feature::getFeatures(), self::JSON],
            'Info\GeoIp::get' => [fn () => GeoIp::get(), self::JSON],
            'Info\ReleaseChannel::getReleaseChannels' => [fn () => ReleaseChannel::getReleaseChannels(), self::JSON],
            'Resources\Resource::getResources' => [fn (#[\SensitiveParameter] string $t) => Resource::getResources($t), self::JSON],
            'Resources\Resource::getServers' => [fn (#[\SensitiveParameter] string $t) => Resource::getServers($t), self::JSON],
            'Server\ClaimToken::get' => [fn (#[\SensitiveParameter] string $t) => ClaimToken::get($t), self::JSON],
            'Sharing\LibrarySection::getSections' => [fn (#[\SensitiveParameter] string $t) => LibrarySection::getSections($t, 'abc123'), self::XML],
            'Sharing\ServerUser::getServerUsers' => [fn (#[\SensitiveParameter] string $t) => ServerUser::getServerUsers($t), self::JSON],
            'Sharing\SharedServer::getSharedServers' => [fn (#[\SensitiveParameter] string $t) => SharedServer::getSharedServers($t, 'abc123'), self::XML],
            'Sharing\SharedServer::invite' => [fn (#[\SensitiveParameter] string $t) => SharedServer::invite($t, 'abc123', 'dave', [1]), self::XML],
            'Sharing\SharedServer::update' => [fn (#[\SensitiveParameter] string $t) => SharedServer::update($t, 'abc123', 5, [1]), self::NONE],
            'Sharing\SharedServer::remove' => [fn (#[\SensitiveParameter] string $t) => SharedServer::remove($t, 'abc123', 5), self::NONE],
            'Sharing\User::getUsers' => [fn (#[\SensitiveParameter] string $t) => User::getUsers($t), self::XML],
        ];
    }

    /**
     * @return array<string, array{\Closure(string): mixed, string, int, class-string<HttpException>}>
     */
    public static function statusProvider(): array
    {
        $classes = [
            401 => UnauthorizedException::class,
            403 => ForbiddenException::class,
            404 => NotFoundException::class,
            410 => GoneException::class,
            429 => RateLimitedException::class,
            500 => HttpException::class,
            503 => HttpException::class,
        ];

        $cases = [];
        foreach (self::endpointProvider() as $name => [$call])
        {
            foreach ($classes as $code => $class)
            {
                // verifyUserAccessToken() answers false for 401; a refused switch is always Unauthorized
                if ($name === 'Auth::verifyUserAccessToken' && $code === 401) continue;
                if ($name === 'Home\HomeUser::switchUser' && $code === 403) $class = UnauthorizedException::class;

                $cases[\sprintf('%s HTTP %d', $name, $code)] = [$call, $name, $code, $class];
            }
        }

        return $cases;
    }

    /**
     * @param \Closure(string): mixed $call
     * @param class-string<HttpException> $class
     */
    #[DataProvider('statusProvider')]
    public function testStatusCodeMapsToItsException(\Closure $call, string $name, int $code, string $class): void
    {
        $this->transport->queue($code, 'application/json', '{"error":"' . self::TOKEN . '"}', retry_after: 42);

        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (HttpException $e)
        {
            $this->assertSame($class, $e::class, $name);
            $this->assertSame($code, $e->getStatusCode());
            $this->assertInstanceOf(PlexTvAPIException::class, $e);
            if ($e instanceof RateLimitedException)
                $this->assertSame(42, $e->getRetryAfter());

            // only the method and a fixed path template: no query string, no ids, no body, no token
            $this->assertMatchesRegularExpression('#^(GET|POST|PUT|DELETE) /api/[A-Za-z0-9_./{}]+: unexpected HTTP response code: \d{3}$#', $e->getMessage());
            $this->assertStringNotContainsString('abc123', $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
        }
    }

    public function testVerifyUserAccessTokenIsFalseOnlyForUnauthorized(): void
    {
        $this->transport->queue(401, 'application/json', '{}');
        $this->assertFalse(Auth::verifyUserAccessToken(self::TOKEN));

        $this->transport->queue(403, 'application/json', '{}');
        $this->expectException(ForbiddenException::class);
        Auth::verifyUserAccessToken(self::TOKEN);
    }

    /**
     * @return array<string, array{\Closure(string): mixed}>
     */
    public static function allEndpointProvider(): array
    {
        return \array_map(fn (array $case): array => [$case[0]], self::endpointProvider());
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('allEndpointProvider')]
    public function testTransportFailureIsATransportException(\Closure $call): void
    {
        $this->transport->queue(0, null, false, 'Could not resolve host: plex.tv?X-Plex-Token=' . self::TOKEN, \CURLE_COULDNT_RESOLVE_HOST);

        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (TransportException $e)
        {
            // the generic description of the curl error code, not curl_error() text that echoes the URL
            $this->assertStringContainsString('HTTP request failed: ', $e->getMessage());
            $this->assertStringNotContainsString('X-Plex-Token', $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
        }
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('allEndpointProvider')]
    public function testOversizedReplyIsATransportException(\Closure $call): void
    {
        $this->transport->queue(0, null, false, '', \CURLE_FILESIZE_EXCEEDED);
        $this->expectException(TransportException::class);
        $call(self::TOKEN);
    }

    /**
     * @return array<string, array{\Closure(string): mixed, ?string, string}>
     */
    public static function malformedReplyProvider(): array
    {
        $cases = [];
        foreach (self::endpointProvider() as $name => [$call, $kind])
        {
            if ($kind === self::NONE) continue;

            $type = $kind === self::JSON ? 'application/json' : 'application/xml';
            $other = $kind === self::JSON ? 'application/xml' : 'application/json';
            $marker = self::TOKEN;

            $cases[$name . ' HTML error page'] = [$call, 'text/html; charset=utf-8', '<html><body>' . $marker . '</body></html>'];
            $cases[$name . ' wrong structured type'] = [$call, $other, $kind === self::JSON ? '<MediaContainer/>' : '{"token":"' . $marker . '"}'];
            $cases[$name . ' no Content-Type'] = [$call, null, $kind === self::JSON ? '{}' : '<MediaContainer/>'];
            $cases[$name . ' empty body'] = [$call, $type, ''];
            $cases[$name . ' truncated body'] = [$call, $type, $kind === self::JSON ? '{"authToken":"' . $marker : '<MediaContainer authToken="' . $marker . '"><User'];
        }

        return $cases;
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('malformedReplyProvider')]
    public function testMalformedReplyIsUnexpected(\Closure $call, ?string $mime_type, string $body): void
    {
        $this->transport->queue(200, $mime_type, $body);

        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
        }
    }

    /**
     * @return array<string, array{\Closure(string): mixed, string, string, string}> The call, the MIME type and body
     *     of a reply that carries a secret, and the secret's marker.
     */
    public static function returnedSecretProvider(): array
    {
        $json = 'application/json';
        return [
            'Account authToken' => [fn (#[\SensitiveParameter] string $t) => Account::get($t), $json, '{"id":1,"uuid":"u1","username":"a","title":"A","authToken":"returned-secret-1"}', 'returned-secret-1'],
            'Auth::createPin authToken' => [fn () => Auth::createPin(), $json, '{"id":1,"code":"abcdef","authToken":"returned-secret-2"}', 'returned-secret-2'],
            'Auth::checkPin authToken' => [fn () => Auth::checkPin(1, 'abcdef'), $json, '{"id":1,"code":"abcdef","authToken":"returned-secret-3"}', 'returned-secret-3'],
            'Device token' => [fn (#[\SensitiveParameter] string $t) => Device::getDevices($t), $json, '[{"id":1,"name":"n","clientIdentifier":"c","token":"returned-secret-4"}]', 'returned-secret-4'],
            'HomeUser authToken' => [fn (#[\SensitiveParameter] string $t) => HomeUser::getHomeUsers($t), $json, '[{"id":1,"uuid":"u1","title":"A","authToken":"returned-secret-5"}]', 'returned-secret-5'],
            'HomeUser::switchUser token' => [fn (#[\SensitiveParameter] string $t) => HomeUser::switchUser($t, 'u1'), $json, '{"authenticationToken":"returned-secret-6"}', 'returned-secret-6'],
            'Resource accessToken' => [fn (#[\SensitiveParameter] string $t) => Resource::getResources($t), $json, '[{"name":"n","clientIdentifier":"c","accessToken":"returned-secret-7"}]', 'returned-secret-7'],
            'ClaimToken token' => [fn (#[\SensitiveParameter] string $t) => ClaimToken::get($t), $json, '{"token":"claim-returnedSecret8"}', 'returnedSecret8'],
            'ServerUser accessToken' => [fn (#[\SensitiveParameter] string $t) => ServerUser::getServerUsers($t), $json, '[{"id":1,"accessToken":"returned-secret-9","authToken":"returned-secret-9"}]', 'returned-secret-9'],
            'SharedServer accessToken' => [fn (#[\SensitiveParameter] string $t) => SharedServer::getSharedServers($t, 'abc123'), 'application/xml', '<MediaContainer><SharedServer id="1" accessToken="returned-secret-10"/></MediaContainer>', 'returned-secret-10'],
        ];
    }

    /**
     * Tokens that Plex.tv returns are secrets too: none may show up in any common dump of the result, and a result
     * that holds one cannot be serialized with it.
     *
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('returnedSecretProvider')]
    public function testReturnedSecretsNeverAppearInDumps(\Closure $call, string $mime_type, string $body, string $marker): void
    {
        $this->transport->queue(200, $mime_type, $body);
        $result = $call(self::TOKEN);

        $this->assertStringNotContainsString($marker, \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest::dumps($result));
        $this->assertStringNotContainsString($marker, (string) \json_encode($result, \JSON_PARTIAL_OUTPUT_ON_ERROR));

        try
        {
            $this->assertStringNotContainsString($marker, \serialize($result));
        }
        catch (\LogicException)
        {
            // a Secret refuses to be serialized, which is just as safe
        }
    }

    /**
     * @return array<string, array{\Closure(string): mixed, string}>
     */
    public static function nonObjectJsonProvider(): array
    {
        $cases = [];
        foreach (self::endpointProvider() as $name => [$call, $kind])
        {
            if ($kind !== self::JSON) continue;

            foreach (['null' => 'null', 'number' => '42', 'string' => '"' . self::TOKEN . '"', 'list of scalars' => '[1,2]'] as $label => $body)
                $cases[\sprintf('%s %s', $name, $label)] = [$call, $body];
        }

        return $cases;
    }

    /**
     * Every JSON endpoint expects an object, a list of objects, or (for webhooks) a list of URL strings; scalars and
     * lists of numbers are refused rather than coerced.
     *
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('nonObjectJsonProvider')]
    public function testUnexpectedJsonShapeIsUnexpected(\Closure $call, string $body): void
    {
        $this->transport->queue(200, 'application/json', $body);

        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertStringNotContainsString('secret-token', (string) $e);
        }
    }
}
