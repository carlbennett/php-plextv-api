<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Auth;

use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Auth\Pin;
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

    public function testGetInteractiveAuthUrlMatchesTheZeroXOutput(): void
    {
        Config::$client_id = 'client id';
        Config::$product = 'My App';
        $pin = new Pin(['id' => 1234, 'code' => 'ABCD']);

        try
        {
            // the same URL that 0.x built with getInteractiveAuthUrl('client id', 'ABCD', $forward, 'My App')
            $this->assertSame(
                'https://app.plex.tv/auth#?clientID=client%20id&code=ABCD'
                . '&forwardUrl=https%3A%2F%2Fexample.com%2Fplex%2Fauth%3Fa%3D1%26b%3D2'
                . '&context%5Bdevice%5D%5Bproduct%5D=My%20App',
                Auth::getInteractiveAuthUrl($pin, 'https://example.com/plex/auth?a=1&b=2')
            );
        }
        finally
        {
            Config::$product = 'php-plextv-api';
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badInteractiveForwardUrlProvider(): array
    {
        return [
            'plain http' => ['http://evil.example/'],
            'javascript' => ['javascript:alert(1)'],
            'scheme-relative' => ['//evil.example/'],
            'credentials' => ['https://user@evil.example/'],
            'fragment' => ['https://example.com/#x'],
            'no host' => ['https:///x'],
            'newline' => ["https://example.com/\n"],
            'empty' => [''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badInteractiveForwardUrlProvider')]
    public function testGetInteractiveAuthUrlRejectsUnsafeForwardUrl(string $forward): void
    {
        Config::$client_id = 'client id';
        try
        {
            Auth::getInteractiveAuthUrl(new Pin(['id' => 1, 'code' => 'ABCD']), $forward);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertStringStartsWith('the forward URL must', $e->getMessage());
            if ($forward !== '') $this->assertStringNotContainsString($forward, $e->getMessage());
        }
    }

    public function testGetInteractiveAuthUrlAllowsLocalhostOverHttp(): void
    {
        Config::$client_id = 'client id';
        $url = Auth::getInteractiveAuthUrl(new Pin(['id' => 1, 'code' => 'ABCD']), 'http://localhost:8080/plex/auth?x=1');
        $this->assertStringContainsString('forwardUrl=http%3A%2F%2Flocalhost%3A8080%2Fplex%2Fauth%3Fx%3D1', $url);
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

    public function testVerifyUserAccessTokenWithEmptyTokenIsFalse(): void
    {
        $this->assertFalse(Auth::verifyUserAccessToken(''));
        $this->assertSame([], $this->transport->requests);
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

    public function testVerifyUserAccessTokenDoesNotFollowRedirects(): void
    {
        $this->transport->queue(302, 'text/html', 'Found');
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('unexpected HTTP response code: 302');
        Auth::verifyUserAccessToken('secret-token');
    }
}
