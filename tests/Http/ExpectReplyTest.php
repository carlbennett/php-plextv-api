<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Http;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type Reply from HttpRequest
 */
class ExpectReplyTest extends TestCase
{
    /**
     * @return Reply
     */
    private static function reply(int $code, ?string $mime_type, string|false $body = '{}', string $error = '', int $error_code = 0): array
    {
        return [
            'sent_headers' => [],
            'reply' => $body,
            'error' => $error,
            'error_code' => $error_code,
            'url' => 'https://plex.invalid/',
            'reply_http_code' => $code,
            'reply_mime_type' => $mime_type,
            'retry_after' => null,
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function charsetProvider(): array
    {
        return [
            'no charset' => ['application/json', ''],
            'charset' => ['application/json; charset=utf-8', 'utf-8'],
            'quoted charset' => ['application/json; charset="UTF-8"', 'UTF-8'],
            'extra parameters' => ['Application/JSON;version=2; Charset=utf-8', 'utf-8'],
        ];
    }

    #[DataProvider('charsetProvider')]
    public function testReturnsCharsetFromContentType(string $content_type, string $charset): void
    {
        $this->assertSame($charset, HttpRequest::expectReply(self::reply(200, $content_type), 'application/json'));
    }

    public function testAcceptsListedHttpCodes(): void
    {
        $this->assertSame('', HttpRequest::expectReply(self::reply(201, 'application/json'), 'application/json', [200, 201]));
    }

    /**
     * @return array<string, array{Reply, string}>
     */
    public static function badReplyProvider(): array
    {
        return [
            'transport failure' => [self::reply(0, null, false, 'Could not resolve host: plex.tv', \CURLE_COULDNT_RESOLVE_HOST), 'HTTP request failed: ' . \curl_strerror(\CURLE_COULDNT_RESOLVE_HOST)],
            'transport failure without code' => [self::reply(0, null, false), 'HTTP request failed: unknown error'],
            'unexpected code' => [self::reply(500, 'application/json'), 'unexpected HTTP response code: 500'],
            'empty body' => [self::reply(200, 'application/json', ''), 'empty HTTP response'],
            'missing content type' => [self::reply(200, null), 'HTTP response has no Content-Type'],
            'wrong content type' => [self::reply(200, 'text/html; charset=utf-8'), 'unexpected MIME-type returned: text/html'],
            'control characters in content type' => [self::reply(200, "text/\x1b[31mhtml"), 'unexpected MIME-type returned: text/[31mhtml'],
        ];
    }

    public function testTransportFailureDoesNotEchoTheUrl(): void
    {
        $reply = self::reply(0, null, false, 'Failed to connect to plex.invalid/?X-Plex-Token=secret-token-XYZ', \CURLE_COULDNT_CONNECT);
        try
        {
            HttpRequest::expectReply($reply, 'application/json');
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
        }
    }

    /**
     * @param Reply $reply
     */
    #[DataProvider('badReplyProvider')]
    public function testRejectsBadReplies(array $reply, string $message): void
    {
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage($message);
        HttpRequest::expectReply($reply, 'application/json');
    }
}
