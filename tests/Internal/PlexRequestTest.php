<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Internal;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException;
use \CarlBennett\PlexTvAPI\Exceptions\GoneException;
use \CarlBennett\PlexTvAPI\Exceptions\HttpException;
use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\RateLimitedException;
use \CarlBennett\PlexTvAPI\Exceptions\TransportException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\PlexRequest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

class PlexRequestTest extends ApiTestCase
{
    public function testSendsIdentityHeaders(): void
    {
        Config::$product = 'My App';
        Config::$version = '2.3.4';
        Config::$platform = 'Linux';
        Config::$device_name = 'Server Room';
        $this->transport->queue(200, 'application/json', '{}');

        PlexRequest::json('GET', '/api/v2/user', self::TOKEN);
        $request = $this->transport->lastRequest();

        $this->assertSame('My App', self::header($request, 'X-Plex-Product'));
        $this->assertSame('2.3.4', self::header($request, 'X-Plex-Version'));
        $this->assertSame('Linux', self::header($request, 'X-Plex-Platform'));
        $this->assertSame(\PHP_VERSION, self::header($request, 'X-Plex-Platform-Version'));
        $this->assertSame('Server Room', self::header($request, 'X-Plex-Device-Name'));
        $this->assertSame('test-client-id', self::header($request, 'X-Plex-Client-Identifier'));
        $this->assertSame('application/json', self::header($request, 'Accept'));
        $this->assertRequest('GET', '/api/v2/user');
    }

    public function testDeviceNameFallsBackToProduct(): void
    {
        Config::$product = 'My App';
        $this->transport->queue(204);
        PlexRequest::send('DELETE', '/x', self::TOKEN);
        $this->assertSame('My App', self::header($this->transport->lastRequest(), 'X-Plex-Device-Name'));
    }

    public function testDefaultVersionIsTheLibraryVersion(): void
    {
        $this->transport->queue(204);
        PlexRequest::send('GET', '/x', self::TOKEN);
        $this->assertSame(Config::VERSION, self::header($this->transport->lastRequest(), 'X-Plex-Version'));
    }

    public function testTokenRequestsRequireClientIdBeforeSending(): void
    {
        Config::$client_id = null;
        try
        {
            PlexRequest::send('GET', '/api/v2/user', self::TOKEN, requireClientId: false);
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringContainsString('Config::$client_id must be set', $e->getMessage());
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testPublicRequestsMayOmitClientId(): void
    {
        Config::$client_id = null;
        $this->transport->queue(200, 'application/json', '[]');
        PlexRequest::json('GET', '/api/v2/features', requireClientId: false);

        $request = $this->transport->lastRequest();
        $this->assertNull(self::header($request, 'X-Plex-Client-Identifier'));
        $this->assertNull(self::header($request, 'X-Plex-Token'));
    }

    public function testEmptyTokenIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PlexRequest::send('GET', '/api/v2/user', '');
    }

    /**
     * @return array<string, array{\Closure(): mixed}>
     */
    public static function headerInjectionProvider(): array
    {
        return [
            'token' => [fn () => PlexRequest::send('GET', '/x', "a\r\nX-Injected: b")],
            'client id' => [function () { Config::$client_id = "a\nb"; PlexRequest::send('GET', '/x', 'token'); }],
            'product' => [function () { Config::$product = "a\0b"; PlexRequest::send('GET', '/x', 'token'); }],
            'device name' => [function () { Config::$device_name = "a\rb"; PlexRequest::send('GET', '/x', 'token'); }],
        ];
    }

    /**
     * @param \Closure(): mixed $send
     */
    #[DataProvider('headerInjectionProvider')]
    public function testHeaderInjectionIsRejected(\Closure $send): void
    {
        try
        {
            $send();
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testPathParametersAreEncoded(): void
    {
        $this->transport->queue(204);
        PlexRequest::send('DELETE', '/api/v2/things/{id}/x', self::TOKEN, ['a b' => 'c&d'], pathParams: ['id' => 'a/b?c#d%2F']);
        $this->assertSame('https://plex.tv/api/v2/things/a%2Fb%3Fc%23d%252F/x?a%20b=c%26d', $this->transport->lastRequest()['url']);
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function unsafePathProvider(): array
    {
        return [
            'empty parameter' => ['/x/{id}', ['id' => '']],
            'dot parameter' => ['/x/{id}', ['id' => '.']],
            'dot-dot parameter' => ['/x/{id}', ['id' => '..']],
            'unfilled placeholder' => ['/x/{id}', []],
            'relative path' => ['x', []],
            'scheme-relative path' => ['//evil.example/x', []],
            'absolute URL' => ['https://evil.example/x', []],
            'query in path' => ['/x?token=1', []],
            'dot segment' => ['/x/../y', []],
        ];
    }

    /**
     * @param array<string, string> $params
     */
    #[DataProvider('unsafePathProvider')]
    public function testUnsafePathsAreRejected(string $path, array $params): void
    {
        try
        {
            PlexRequest::send('GET', $path, self::TOKEN, pathParams: $params);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function baseUrlProvider(): array
    {
        return [
            'plex.tv' => ['https://plex.tv', 'https://plex.tv/x'],
            'trailing slash' => ['https://plex.tv/', 'https://plex.tv/x'],
            'loopback' => ['http://127.0.0.1:8080', 'http://127.0.0.1:8080/x'],
            'localhost' => ['http://localhost', 'http://localhost/x'],
            'other https host' => ['https://evil.example', null],
            'plain http plex.tv' => ['http://plex.tv', null],
            'lookalike' => ['https://plex.tv.evil.example', null],
            'credentials' => ['http://user:pass@127.0.0.1', null],
            'path' => ['http://127.0.0.1/api', null],
            'file' => ['file:///etc', null],
        ];
    }

    #[DataProvider('baseUrlProvider')]
    public function testBaseUrlIsValidated(string $base, ?string $expected): void
    {
        Config::$base_url = $base;
        \CarlBennett\PlexTvAPI\Http\HttpRequest::$protocols = 'http,https';
        $this->transport->queue(204);

        if ($expected === null)
        {
            $this->expectException(PlexTvAPIException::class);
            $this->expectExceptionMessage('Config::$base_url must be');
        }

        PlexRequest::send('GET', '/x', self::TOKEN);
        $this->assertSame($expected, $this->transport->lastRequest()['url']);
    }

    /**
     * @return array<string, array{int, class-string<HttpException>}>
     */
    public static function statusProvider(): array
    {
        return [
            'HTTP 401' => [401, UnauthorizedException::class],
            'HTTP 403' => [403, ForbiddenException::class],
            'HTTP 404' => [404, NotFoundException::class],
            'HTTP 410' => [410, GoneException::class],
            'HTTP 429' => [429, RateLimitedException::class],
            'HTTP 500' => [500, HttpException::class],
            'HTTP 302' => [302, HttpException::class],
        ];
    }

    /**
     * @param class-string<HttpException> $class
     */
    #[DataProvider('statusProvider')]
    public function testStatusCodesMapToExceptions(int $code, string $class): void
    {
        $this->transport->queue($code, 'application/json', '{"authToken":"' . self::TOKEN . '","error":"' . self::TOKEN . '"}');

        try
        {
            PlexRequest::json('GET', '/api/v2/resources', self::TOKEN, ['includeHttps' => 1]);
            $this->fail('expected an exception');
        }
        catch (HttpException $e)
        {
            $this->assertSame($class, $e::class);
            $this->assertInstanceOf(PlexTvAPIException::class, $e);
            $this->assertSame($code, $e->getStatusCode());
            $this->assertSame(\sprintf('GET /api/v2/resources: unexpected HTTP response code: %d', $code), $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
            $this->assertStringNotContainsString('includeHttps', $e->getMessage());
        }
    }

    /**
     * @return array<string, array{?int, ?int}>
     */
    public static function retryAfterProvider(): array
    {
        return ['with Retry-After' => [120, 120], 'without Retry-After' => [null, null], 'capped' => [10 ** 9, RateLimitedException::MAX_RETRY_AFTER]];
    }

    #[DataProvider('retryAfterProvider')]
    public function testRateLimitedCarriesRetryAfter(?int $retry_after, ?int $expected): void
    {
        $this->transport->queue(429, 'text/plain', 'slow down', retry_after: $retry_after);

        try
        {
            PlexRequest::send('GET', '/x', self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (RateLimitedException $e)
        {
            $this->assertSame(429, $e->getStatusCode());
            $this->assertSame($expected, $e->getRetryAfter());
        }
    }

    public function testTransportFailureThrows(): void
    {
        $this->transport->queue(0, null, false, 'Failed to connect to plex.tv port 443', \CURLE_COULDNT_CONNECT);
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('GET /x: HTTP request failed: ' . \curl_strerror(\CURLE_COULDNT_CONNECT));
        PlexRequest::send('GET', '/x', self::TOKEN);
    }

    public function testOversizedReplyIsATransportException(): void
    {
        $this->transport->queue(0, null, false, '', \CURLE_FILESIZE_EXCEEDED);
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Maximum file size exceeded');
        PlexRequest::json('GET', '/x', self::TOKEN);
    }

    /**
     * @return array<string, array{int, ?string, string, string}>
     */
    public static function badJsonReplyProvider(): array
    {
        return [
            'HTML error page' => [200, 'text/html', '<html>' . self::TOKEN . '</html>', 'unexpected MIME-type returned: text/html'],
            'empty' => [200, 'application/json', '', 'empty HTTP response'],
            'malformed' => [200, 'application/json', '{"authToken":"' . self::TOKEN, 'malformed JSON response'],
            'too deep' => [200, 'application/json', \str_repeat('[', 65) . '"' . self::TOKEN . '"' . \str_repeat(']', 65), 'malformed JSON response'],
            'scalar' => [200, 'application/json', '"' . self::TOKEN . '"', 'JSON response is not an object or list'],
        ];
    }

    #[DataProvider('badJsonReplyProvider')]
    public function testBadJsonRepliesThrow(int $code, ?string $mime_type, string $body, string $message): void
    {
        $this->transport->queue($code, $mime_type, $body);

        try
        {
            PlexRequest::json('GET', '/x', self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertStringContainsString('GET /x: ' . $message, $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
        }
    }

    public function testJsonDepthLimitAllowsSixtyThreeLevels(): void
    {
        $this->transport->queue(200, 'application/json', \str_repeat('[', 63) . \str_repeat(']', 63));
        $this->assertSame(1, \count(PlexRequest::json('GET', '/x', self::TOKEN)));
    }

    public function testBigIntegersStayExact(): void
    {
        $this->transport->queue(200, 'application/json', '{"id":123456789012345678901234567890}');
        $this->assertSame(['id' => '123456789012345678901234567890'], PlexRequest::json('GET', '/x', self::TOKEN));
    }
}
