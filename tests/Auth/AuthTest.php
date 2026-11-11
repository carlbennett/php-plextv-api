<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Auth;

use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Tests\Support\FakeTransport;
use \PHPUnit\Framework\TestCase;

class AuthTest extends TestCase
{
    private FakeTransport $transport;
    /** @var array<string, mixed> */
    private array $server;

    protected function setUp(): void
    {
        Config::$client_id = 'test-client-id';
        $this->server = $_SERVER;
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME']);
        $this->transport = FakeTransport::install();
    }

    protected function tearDown(): void
    {
        FakeTransport::uninstall();
        Config::$client_id = null;
        Auth::$forward_url_base = null;
        Auth::$forward_url_endpoint = '/plex/auth';
        $_SERVER = $this->server;
    }

    public function testRequestsWithoutClientIdThrow(): void
    {
        Config::$client_id = null;
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Config::$client_id must be set');
        Auth::verifyUserAccessToken('token');
    }

    public function testGenerateClientIdReturnsUniqueV4Uuids(): void
    {
        $pattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
        $a = Auth::generateClientId();
        $b = Auth::generateClientId();

        $this->assertMatchesRegularExpression($pattern, $a);
        $this->assertMatchesRegularExpression($pattern, $b);
        $this->assertNotSame($a, $b);
    }

    public function testGetInteractiveAuthUrl(): void
    {
        $url = Auth::getInteractiveAuthUrl('client id', 'ABCD', 'https://example.com/plex/auth?a=1&b=2', 'My App');

        $this->assertSame(
            'https://app.plex.tv/auth#?clientID=client%20id&code=ABCD'
            . '&forwardUrl=https%3A%2F%2Fexample.com%2Fplex%2Fauth%3Fa%3D1%26b%3D2'
            . '&context%5Bdevice%5D%5Bproduct%5D=My%20App',
            $url
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forwardUrlProvider(): array
    {
        return [
            'https' => ['https://example.com', 'https://example.com/plex/auth'],
            'trailing slash' => ['https://example.com/', 'https://example.com/plex/auth'],
            'sub-path and port' => ['https://example.com:8443/app', 'https://example.com:8443/app/plex/auth'],
            'http localhost' => ['http://localhost:8080', 'http://localhost:8080/plex/auth'],
            'http loopback' => ['http://127.0.0.1', 'http://127.0.0.1/plex/auth'],
            'http IPv6 loopback' => ['http://[::1]:8080', 'http://[::1]:8080/plex/auth'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('forwardUrlProvider')]
    public function testGetForwardUrl(string $base, string $expected): void
    {
        Auth::$forward_url_base = $base;
        $this->assertSame($expected, Auth::getForwardUrl());
    }

    public function testGetForwardUrlUsesConfiguredBaseAndEndpoint(): void
    {
        $_SERVER['HTTP_HOST'] = 'attacker.example';
        Auth::$forward_url_base = 'https://example.com/';
        Auth::$forward_url_endpoint = 'return';

        $this->assertSame('https://example.com/return', Auth::getForwardUrl());
    }

    public function testGetForwardUrlIgnoresTheRequestHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'attacker.example';
        $_SERVER['HTTPS'] = 'on';
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Auth::$forward_url_base must be set');
        Auth::getForwardUrl();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badForwardBaseProvider(): array
    {
        return [
            'plain http' => ['http://example.com'],
            'no scheme' => ['example.com'],
            'scheme-relative' => ['//example.com'],
            'credentials' => ['https://user:pass@example.com'],
            'query' => ['https://example.com/?next=x'],
            'fragment' => ['https://example.com/#x'],
            'javascript' => ['javascript:alert(1)'],
            'ftp' => ['ftp://example.com'],
            'whitespace' => ["https://example.com\r\nX: y"],
            'http lookalike host' => ['http://localhost.example.com'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badForwardBaseProvider')]
    public function testGetForwardUrlRejectsUnsafeBase(string $base): void
    {
        Auth::$forward_url_base = $base;
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('must be an absolute https URL');
        Auth::getForwardUrl();
    }

    /**
     * @return array<string, array{int}>
     */
    public static function pinReplyCodeProvider(): array
    {
        return ['200 OK' => [200], '201 Created' => [201]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pinReplyCodeProvider')]
    public function testGeneratePINCodePostsAndReturnsIdAndCode(int $code): void
    {
        $this->transport->queue($code, 'application/json; charset=utf-8', '{"id":1234,"code":"abcd"}');

        $this->assertSame([1234, 'abcd'], Auth::generatePINCode());
        $request = $this->transport->lastRequest();
        $this->assertSame('POST', $request['method']);
        $this->assertSame('https://plex.tv/api/v2/pins?strong=true', $request['url']);
        $this->assertContains('X-Plex-Client-Identifier: test-client-id', $request['headers']);
        $this->assertContains('X-Plex-Product: php-plextv-api', $request['headers']);
    }

    public function testGeneratePINCodeWithoutCodeThrows(): void
    {
        $this->transport->queue(201, 'application/json', '{"id":1234}');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('missing its id or code');
        Auth::generatePINCode();
    }

    public function testGeneratePINCodeWithNonNumericIdThrows(): void
    {
        $this->transport->queue(201, 'application/json', '{"id":"12.5","code":"abcd"}');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('missing its id or code');
        Auth::generatePINCode();
    }

    public function testGeneratePINCodeWithInvalidJsonThrows(): void
    {
        $this->transport->queue(201, 'application/json', '{"id":');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('POST /api/v2/pins: malformed JSON response');
        Auth::generatePINCode();
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function tokenReplyProvider(): array
    {
        return ['valid' => [200, true], 'invalid' => [401, false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tokenReplyProvider')]
    public function testVerifyUserAccessToken(int $code, bool $expected): void
    {
        $this->transport->queue($code, 'application/json', '{}');

        $this->assertSame($expected, Auth::verifyUserAccessToken('secret-token'));
        $request = $this->transport->lastRequest();
        $this->assertSame('https://plex.tv/api/v2/user', $request['url']);
        $this->assertContains('X-Plex-Token: secret-token', $request['headers']);
    }

    /**
     * @return array<string, array{int, class-string<\Throwable>}>
     */
    public static function tokenErrorProvider(): array
    {
        return [
            'HTTP 403' => [403, \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException::class],
            'HTTP 404' => [404, \CarlBennett\PlexTvAPI\Exceptions\NotFoundException::class],
            'HTTP 410' => [410, \CarlBennett\PlexTvAPI\Exceptions\GoneException::class],
            'HTTP 429' => [429, \CarlBennett\PlexTvAPI\Exceptions\RateLimitedException::class],
        ];
    }

    /**
     * @param class-string<\Throwable> $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('tokenErrorProvider')]
    public function testVerifyUserAccessTokenThrowsForOtherErrors(int $code, string $class): void
    {
        $this->transport->queue($code, 'application/json', '{"authToken":"secret-token"}');

        try
        {
            Auth::verifyUserAccessToken('secret-token');
            $this->fail('expected an exception');
        }
        catch (\Throwable $e)
        {
            $this->assertInstanceOf($class, $e);
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
        }
    }

    public function testVerifyUserAccessTokenTransportFailureThrows(): void
    {
        $this->transport->queue(0, null, false);
        $this->expectException(\CarlBennett\PlexTvAPI\Exceptions\TransportException::class);
        Auth::verifyUserAccessToken('secret-token');
    }

    public function testVerifyUserAccessTokenUnexpectedCodeThrows(): void
    {
        $this->transport->queue(500, 'application/json', '{}');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('unexpected HTTP response code: 500');
        Auth::verifyUserAccessToken('secret-token');
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function pinTokenProvider(): array
    {
        return [
            'signed in' => ['{"id":1234,"code":"abcd","authToken":"user-token"}', 'user-token'],
            'not signed in yet' => ['{"id":1234,"code":"abcd","authToken":null}', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pinTokenProvider')]
    public function testVerifyPINCode(string $body, ?string $expected): void
    {
        $this->transport->queue(200, 'application/json', $body);

        $this->assertSame($expected, Auth::verifyPINCode('1234', 'abcd'));
        $this->assertSame('https://plex.tv/api/v2/pins/1234?code=abcd', $this->transport->lastRequest()['url']);
    }

    public function testVerifyPINCodeRejectsNonNumericId(): void
    {
        try
        {
            Auth::verifyPINCode('../user', 'abcd');
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertSame('PIN id must be numeric', $e->getMessage(), 'the caller\'s input is not echoed');
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testVerifyUserAccessTokenDoesNotFollowRedirects(): void
    {
        $this->transport->queue(302, 'text/html', 'Found');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('unexpected HTTP response code: 302');
        Auth::verifyUserAccessToken('secret-token');
    }
}
