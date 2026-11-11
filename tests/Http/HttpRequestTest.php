<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Http;

use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \CarlBennett\PlexTvAPI\Tests\Support\FakeTransport;
use \CarlBennett\PlexTvAPI\Tests\Support\LocalServer;
use \PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type Reply from HttpRequest
 */
class HttpRequestTest extends TestCase
{
    private static LocalServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = new LocalServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    protected function setUp(): void
    {
        HttpRequest::$protocols = 'http,https'; // the local test server only speaks http
    }

    protected function tearDown(): void
    {
        HttpRequest::$protocols = 'https';
        FakeTransport::uninstall();
        HttpRequest::$connect_timeout = 3;
        HttpRequest::$max_redirects = 10;
        HttpRequest::$max_response_bytes = 8 * 1024 * 1024;
        HttpRequest::$timeout = 30;
    }

    /**
     * @param Reply $reply
     * @return array<string, mixed> The request as the test server saw it.
     */
    private function echo(array $reply): array
    {
        $this->assertSame(200, $reply['reply_http_code']);
        $this->assertIsString($reply['reply']);
        return \json_decode($reply['reply'], true, 512, \JSON_THROW_ON_ERROR);
    }

    public function testGetRequestReturnsReply(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo?a=1'));
        $echo = $this->echo($reply);

        $this->assertSame('GET', $echo['method']);
        $this->assertSame(['a' => '1'], $echo['query']);
        $this->assertSame('application/json; charset=utf-8', $reply['reply_mime_type']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function methodProvider(): array
    {
        return [
            'DELETE' => [HttpRequest::METHOD_DELETE],
            'GET' => [HttpRequest::METHOD_GET],
            'OPTIONS' => [HttpRequest::METHOD_OPTIONS],
            'POST' => [HttpRequest::METHOD_POST],
            'PUT' => [HttpRequest::METHOD_PUT],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('methodProvider')]
    public function testRequestMethodIsSentWithoutForm(string $method): void
    {
        $echo = $this->echo(HttpRequest::execute($method, self::$server->url('/echo')));
        $this->assertSame($method, $echo['method']);
    }

    public function testHeadRequestReturnsNoBody(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_HEAD, self::$server->url('/echo'));
        $this->assertSame(200, $reply['reply_http_code']);
        $this->assertSame('', $reply['reply']);
    }

    public function testFormIsSentUrlEncodedByDefault(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_POST, self::$server->url('/echo'), '', ['a' => '1', 'b' => 'x y']));

        $this->assertSame('POST', $echo['method']);
        $this->assertSame('application/x-www-form-urlencoded', $echo['headers']['Content-Type']);
        $this->assertSame('a=1&b=x+y', $echo['body']);
        $this->assertSame(['a' => '1', 'b' => 'x y'], $echo['post']);
    }

    public function testListFieldsAreSentAsRepeatedBrackets(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_POST, self::$server->url('/echo'), '', ['urls' => ['https://a/1', 'https://b/2'], 'x' => true]));
        $this->assertSame('urls%5B%5D=https%3A%2F%2Fa%2F1&urls%5B%5D=https%3A%2F%2Fb%2F2&x=1', $echo['body']);
        $this->assertSame(['urls' => ['https://a/1', 'https://b/2'], 'x' => '1'], $echo['post']);
    }

    public function testEmptyListFieldIsSentEmpty(): void
    {
        $this->assertSame('urls%5B%5D=', HttpRequest::encodeForm('', ['urls' => []]));
        $this->assertSame('a%5Bb%5D=1&n=0', HttpRequest::encodeForm('', ['a' => ['b' => 1], 'skip' => null, 'n' => 0]));
    }

    public function testFormIsSentAsJsonWhenRequested(): void
    {
        $form = ['server_id' => 'abc', 'shared_server' => ['library_section_ids' => [1, 2]], 'url' => 'https://x/y'];
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_PUT, self::$server->url('/echo'), 'application/json', $form));

        $this->assertSame('PUT', $echo['method']);
        $this->assertSame('application/json', $echo['headers']['Content-Type']);
        $this->assertSame('{"server_id":"abc","shared_server":{"library_section_ids":[1,2]},"url":"https://x/y"}', $echo['body']);
    }

    public function testFormIsSentAsMultipartWhenRequested(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_POST, self::$server->url('/echo'), 'multipart/form-data', ['a' => '1']));

        $this->assertStringStartsWith('multipart/form-data; boundary=', $echo['headers']['Content-Type']);
        $this->assertSame(['a' => '1'], $echo['post']);
    }

    public function testDefaultHeadersIdentifyTheLibrary(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo')));

        $this->assertStringStartsWith('php-plextv-api', $echo['headers']['User-Agent']);
        $this->assertArrayNotHasKey('Range', $echo['headers']);
    }

    public function testExtraHeadersAreSent(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo'), '', null, ['X-Test: yes']));
        $this->assertSame('yes', $echo['headers']['X-Test']);
    }

    public function testUrlIsTheEffectiveUrlAfterRedirects(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/redirect'));

        $this->assertSame(['redirected' => '1'], $this->echo($reply)['query']);
        $this->assertSame(self::$server->url('/echo?redirected=1'), $reply['url']);
        $this->assertSame('', $reply['error']);
    }

    public function testRedirectDoesNotSendReferer(): void
    {
        $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/redirect?X-Plex-Token=secret')));
        $this->assertArrayNotHasKey('Referer', $echo['headers']);
    }

    public function testPlainHttpIsRefusedByDefault(): void
    {
        HttpRequest::$protocols = 'https';
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function disallowedUrlProvider(): array
    {
        return [
            'file' => ['file:///etc/passwd'],
            'gopher' => ['gopher://127.0.0.1/'],
            'dict' => ['dict://127.0.0.1/'],
            'no scheme' => ['/etc/passwd'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('disallowedUrlProvider')]
    public function testOtherProtocolsAreRefused(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute(HttpRequest::METHOD_GET, $url);
    }

    public function testProtocolsCannotBeWidenedBeyondHttp(): void
    {
        HttpRequest::$protocols = 'https,file';
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute(HttpRequest::METHOD_GET, 'file:///etc/passwd');
    }

    public function testRedirectWithCredentialIsNotFollowed(): void
    {
        $log = \tempnam(\sys_get_temp_dir(), 'plextv-log');
        $this->assertIsString($log);
        $other = new LocalServer($log);

        try
        {
            $port = (int) \parse_url($other->base_url, \PHP_URL_PORT);
            $url = self::$server->url('/redirect-to?port=' . $port);

            $reply = HttpRequest::execute(HttpRequest::METHOD_GET, $url, '', null, ['X-Plex-Token: secret-token-XYZ']);
            $this->assertSame(302, $reply['reply_http_code']);
            $this->assertSame('', (string) \file_get_contents($log), 'the redirect target must not be contacted');

            // without a credential, the same redirect is followed, so the check above is meaningful
            $echo = $this->echo(HttpRequest::execute(HttpRequest::METHOD_GET, $url));
            $this->assertSame(['redirected' => '1'], $echo['query']);
            $this->assertStringContainsString('redirected=1', (string) \file_get_contents($log));
            $this->assertStringNotContainsString('secret-token', (string) \file_get_contents($log));
        }
        finally
        {
            $other->stop();
            \unlink($log);
        }
    }

    public function testRedirectWithSecretQueryIsNotFollowed(): void
    {
        $log = \tempnam(\sys_get_temp_dir(), 'plextv-log');
        $this->assertIsString($log);
        $other = new LocalServer($log);

        try
        {
            $port = (int) \parse_url($other->base_url, \PHP_URL_PORT);
            $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/redirect-to?port=' . $port . '&code=pin-code-XYZ'), '', null, [], true);

            $this->assertSame(302, $reply['reply_http_code']);
            $this->assertSame('', (string) \file_get_contents($log), 'the redirect target must not be contacted');
            $this->assertSame(self::$server->url('/redirect-to?' . HttpRequest::REDACTED), $reply['url']);
            $this->assertStringNotContainsString('pin-code', \print_r(['reply' => ''] + $reply, true));
        }
        finally
        {
            $other->stop();
            \unlink($log);
        }
    }

    public function testRedactQuery(): void
    {
        $this->assertSame('https://plex.tv/api/v2/pins/1?[redacted]', HttpRequest::redactQuery('https://plex.tv/api/v2/pins/1?code=abc'));
        $this->assertSame('https://plex.tv/x', HttpRequest::redactQuery('https://plex.tv/x'));
    }

    public function testSentHeadersRedactCredentials(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo'), '', null, [
            'X-Plex-Token: secret-token-XYZ', 'authorization: Bearer secret-token-XYZ', 'X-Test: visible',
        ]);

        // the echo route repeats the request in the body, so check everything but the body
        $this->assertStringNotContainsString('secret-token', \print_r(['reply' => ''] + $reply, true));
        $this->assertContains('X-Plex-Token: ' . HttpRequest::REDACTED, $reply['sent_headers']);
        $this->assertContains('authorization: ' . HttpRequest::REDACTED, $reply['sent_headers']);
        $this->assertContains('X-Test: visible', $reply['sent_headers']);
        $this->assertSame('secret-token-XYZ', $this->echo($reply)['headers']['X-Plex-Token']);
    }

    public function testHandlerRepliesRedactCredentials(): void
    {
        FakeTransport::install()->queue(200, 'application/json', '{}');
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, 'https://plex.invalid/', '', null, ['X-Plex-Token: secret-token-XYZ']);
        $this->assertStringNotContainsString('secret-token', \print_r($reply, true));
    }

    public function testExtraHeaderReplacesInitialHeader(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/echo'), '', null, ['Accept: application/xml']);
        $this->assertSame('application/xml', $this->echo($reply)['headers']['Accept']);
        $this->assertSame(1, \count(\preg_grep('/^accept:/i', $reply['sent_headers']) ?: []));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function oversizedRouteProvider(): array
    {
        return ['chunked' => ['/big'], 'with Content-Length' => ['/big-length']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('oversizedRouteProvider')]
    public function testOversizedReplyIsAborted(string $route): void
    {
        HttpRequest::$max_response_bytes = 1024 * 1024;
        $before = \memory_get_usage();
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url($route . '?bytes=' . (9 * 1024 * 1024)));

        $this->assertFalse($reply['reply']);
        $this->assertSame(\CURLE_FILESIZE_EXCEEDED, $reply['error_code']);
        $this->assertSame(HttpRequest::ERROR_TOO_LARGE, $reply['error']);
        $this->assertLessThan(4 * 1024 * 1024, \memory_get_usage() - $before);
    }

    public function testDefaultSizeLimitAbortsNineMebibytes(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/big?bytes=' . (9 * 1024 * 1024)));
        $this->assertFalse($reply['reply']);
        $this->assertSame(\CURLE_FILESIZE_EXCEEDED, $reply['error_code']);
    }

    public function testReplyWithinSizeLimitIsReturned(): void
    {
        HttpRequest::$max_response_bytes = 1024 * 1024;
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/big?bytes=' . (512 * 1024)));
        $this->assertIsString($reply['reply']);
        $this->assertSame(512 * 1024, \strlen($reply['reply']));
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function badSettingProvider(): array
    {
        return [
            'zero timeout' => ['timeout', 0],
            'negative timeout' => ['timeout', -1],
            'zero connect timeout' => ['connect_timeout', 0],
            'negative redirects' => ['max_redirects', -1],
            'zero size limit' => ['max_response_bytes', 0],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badSettingProvider')]
    public function testOutOfRangeSettingsAreRejected(string $setting, int $value): void
    {
        $transport = FakeTransport::install()->queue(200);
        HttpRequest::${$setting} = $value;

        try
        {
            HttpRequest::execute(HttpRequest::METHOD_GET, 'https://plex.invalid/');
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertStringContainsString($setting, $e->getMessage());
            $this->assertSame([], $transport->requests);
        }
    }

    public function testTransportFailureReportsCurlError(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, 'http://127.0.0.1:1/');

        $this->assertFalse($reply['reply']);
        $this->assertSame(\CURLE_COULDNT_CONNECT, $reply['error_code']);
        $this->assertSame(0, $reply['reply_http_code']);
        $this->assertNull($reply['reply_mime_type']);
        $this->assertNotSame('', $reply['error']);
    }

    public function testSlowReplyTimesOut(): void
    {
        HttpRequest::$timeout = 1;
        $started = \microtime(true);
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/slow'));

        $this->assertFalse($reply['reply']);
        $this->assertStringContainsStringIgnoringCase('timed out', $reply['error']);
        $this->assertLessThan(4, \microtime(true) - $started);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function injectedHeaderProvider(): array
    {
        return [
            'CRLF' => ["X-Test: a\r\nX-Injected: b"],
            'LF' => ["X-Test: a\nX-Injected: b"],
            'NUL' => ["X-Test: a\0b"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('injectedHeaderProvider')]
    public function testHeaderInjectionIsRejected(string $header): void
    {
        FakeTransport::install();
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute(HttpRequest::METHOD_GET, 'https://plex.invalid/', '', null, [$header]);
    }

    public function testFormMimeTypeInjectionIsRejected(): void
    {
        FakeTransport::install();
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute(HttpRequest::METHOD_POST, 'https://plex.invalid/', "text/plain\r\nX-Injected: b", ['a' => '1']);
    }

    public function testEmptyMethodIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HttpRequest::execute('', 'https://plex.invalid/');
    }

    public function testHandlerReplacesTransport(): void
    {
        $transport = FakeTransport::install()->queue(204);
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, 'https://plex.invalid/');

        $this->assertSame(204, $reply['reply_http_code']);
        $this->assertSame('https://plex.invalid/', $transport->lastRequest()['url']);
    }

    /**
     * @return array<string, array{string, ?int}>
     */
    public static function retryAfterProvider(): array
    {
        return [
            'seconds' => ['?after=120', 120],
            'zero' => ['?after=0', 0],
            'past HTTP date' => ['?after=' . \rawurlencode('Wed, 21 Oct 2015 07:28:00 GMT'), 0],
            'garbage' => ['?after=soon', null],
            'negative' => ['?after=-5', null],
            'absent' => ['', null],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('retryAfterProvider')]
    public function testRetryAfterHeaderIsParsed(string $query, ?int $expected): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/rate-limited' . $query));
        $this->assertSame(429, $reply['reply_http_code']);
        $this->assertSame($expected, $reply['retry_after']);
    }

    public function testRetryAfterOfARedirectIsDropped(): void
    {
        $reply = HttpRequest::execute(HttpRequest::METHOD_GET, self::$server->url('/redirect-rate-limited'));
        $this->assertSame(200, $reply['reply_http_code']);
        $this->assertNull($reply['retry_after']);
    }

    public function testRateLimitedReplyBecomesRateLimitedException(): void
    {
        \CarlBennett\PlexTvAPI\Config::$client_id = 'test-client-id';
        \CarlBennett\PlexTvAPI\Config::$base_url = self::$server->base_url;

        try
        {
            \CarlBennett\PlexTvAPI\Internal\PlexRequest::json('GET', '/rate-limited', 'secret-token-XYZ', ['after' => 30]);
            $this->fail('expected an exception');
        }
        catch (\CarlBennett\PlexTvAPI\Exceptions\RateLimitedException $e)
        {
            $this->assertSame(30, $e->getRetryAfter());
            $this->assertSame('GET /rate-limited: unexpected HTTP response code: 429', $e->getMessage());
        }
        finally
        {
            \CarlBennett\PlexTvAPI\Config::$client_id = null;
            \CarlBennett\PlexTvAPI\Config::$base_url = 'https://plex.tv';
        }
    }
}
