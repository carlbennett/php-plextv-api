<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Account;

use \CarlBennett\PlexTvAPI\Account\Webhooks;
use \CarlBennett\PlexTvAPI\Exceptions\ForbiddenException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

class WebhooksTest extends ApiTestCase
{
    private const string LIST = '[{"url":"https://hooks.example/a"},{"url":"https://hooks.example/b"}]';

    private function sentBody(): string
    {
        $request = $this->transport->lastRequest();
        $this->assertNotNull($request['form']);
        return HttpRequest::encodeForm($request['form_mime_type'], $request['form']);
    }

    public function testGet(): void
    {
        $this->transport->queue(200, 'application/json', self::LIST);
        $this->assertSame(['https://hooks.example/a', 'https://hooks.example/b'], Webhooks::get(self::TOKEN));
        $this->assertRequest('GET', '/api/v2/user/webhooks');
    }

    public function testGetAcceptsAListOfStrings(): void
    {
        $this->transport->queue(200, 'application/json', '["https://hooks.example/a"]');
        $this->assertSame(['https://hooks.example/a'], Webhooks::get(self::TOKEN));
    }

    public function testGetWithMalformedEntryThrows(): void
    {
        $this->transport->queue(200, 'application/json', '[{"href":"x"}]');
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Webhook is missing its url attribute');
        Webhooks::get(self::TOKEN);
    }

    public function testWithoutPlexPassIsForbidden(): void
    {
        $this->transport->queue(403, 'application/json', '{"errors":[{"code":1998,"message":"Plex Pass required"}]}');
        $this->expectException(ForbiddenException::class);
        Webhooks::get(self::TOKEN);
    }

    public function testSetSendsOneFieldPerUrl(): void
    {
        $this->transport->queue(204);
        Webhooks::set(self::TOKEN, ['https://hooks.example/a', 'https://hooks.example/b', 'https://hooks.example/a']);

        $this->assertRequest('POST', '/api/v2/user/webhooks');
        $this->assertSame('urls%5B%5D=https%3A%2F%2Fhooks.example%2Fa&urls%5B%5D=https%3A%2F%2Fhooks.example%2Fb', $this->sentBody());
    }

    public function testSetWithEmptyListClearsThem(): void
    {
        $this->transport->queue(204);
        Webhooks::set(self::TOKEN, []);
        $this->assertSame('urls%5B%5D=', $this->sentBody());
    }

    public function testAddAppends(): void
    {
        $this->transport->queue(200, 'application/json', self::LIST)->queue(204);
        Webhooks::add(self::TOKEN, 'https://hooks.example/c');

        $this->assertCount(2, $this->transport->requests);
        $this->assertSame(
            'urls%5B%5D=https%3A%2F%2Fhooks.example%2Fa&urls%5B%5D=https%3A%2F%2Fhooks.example%2Fb&urls%5B%5D=https%3A%2F%2Fhooks.example%2Fc',
            $this->sentBody()
        );
    }

    public function testAddExistingUrlMakesNoPost(): void
    {
        $this->transport->queue(200, 'application/json', self::LIST);
        Webhooks::add(self::TOKEN, 'https://hooks.example/b');

        $this->assertCount(1, $this->transport->requests);
        $this->assertSame('GET', $this->transport->lastRequest()['method']);
    }

    public function testAddKeepsExistingHttpUrls(): void
    {
        $this->transport->queue(200, 'application/json', '[{"url":"http://legacy.example/hook"}]')->queue(204);
        Webhooks::add(self::TOKEN, 'https://hooks.example/c');
        $this->assertStringContainsString('legacy.example', $this->sentBody());
    }

    public function testRemove(): void
    {
        $this->transport->queue(200, 'application/json', self::LIST)->queue(204);
        Webhooks::remove(self::TOKEN, 'https://hooks.example/a');
        $this->assertSame('urls%5B%5D=https%3A%2F%2Fhooks.example%2Fb', $this->sentBody());
    }

    public function testRemoveLastUrlSendsEmptyList(): void
    {
        $this->transport->queue(200, 'application/json', '[{"url":"https://hooks.example/a"}]')->queue(204);
        Webhooks::remove(self::TOKEN, 'https://hooks.example/a');
        $this->assertSame('urls%5B%5D=', $this->sentBody());
    }

    public function testRemoveAbsentUrlMakesNoPost(): void
    {
        $this->transport->queue(200, 'application/json', self::LIST);
        Webhooks::remove(self::TOKEN, 'https://hooks.example/A');
        $this->assertCount(1, $this->transport->requests);
    }

    public function testHttpNeedsExplicitOptIn(): void
    {
        $this->transport->queue(204);
        Webhooks::set(self::TOKEN, ['http://hooks.example/a'], allowInsecure: true);
        $this->assertSame('urls%5B%5D=http%3A%2F%2Fhooks.example%2Fa', $this->sentBody());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badUrlProvider(): array
    {
        return [
            'http' => ['http://hooks.example/a'],
            'javascript' => ['javascript:alert(1)'],
            'file' => ['file:///etc/passwd'],
            'no scheme' => ['hooks.example/a'],
            'scheme-relative' => ['//hooks.example/a'],
            'credentials' => ['https://user:pass@hooks.example/a'],
            'no host' => ['https:///a'],
            'space' => ['https://hooks.example/a b'],
            'newline' => ["https://hooks.example/a\n"],
            'empty' => [''],
            'too long' => ['https://hooks.example/' . \str_repeat('a', 2048)],
        ];
    }

    #[DataProvider('badUrlProvider')]
    public function testBadUrlsAreRejectedBeforeSending(string $url): void
    {
        foreach ([fn () => Webhooks::set(self::TOKEN, [$url]), fn () => Webhooks::add(self::TOKEN, $url)] as $call)
        {
            try
            {
                $call();
                $this->fail('expected an exception');
            }
            catch (\InvalidArgumentException $e)
            {
                $this->assertSame([], $this->transport->requests);
                if ($url !== '') $this->assertStringNotContainsString($url, $e->getMessage());
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function moreBadUrlProvider(): array
    {
        return [
            'no slashes after scheme' => ['https:hooks.example/a'],
            'data' => ['data:text/html,<script>alert(1)</script>'],
            'ftp' => ['ftp://hooks.example/a'],
            'ws' => ['wss://hooks.example/a'],
            'port out of range' => ['https://hooks.example:99999/a'],
            'user only' => ['https://user@hooks.example/a'],
            'tab' => ["https://hooks.example/\ta"],
            'NUL' => ["https://hooks.example/\0"],
            'DEL' => ["https://hooks.example/\x7F"],
            'one past the limit' => ['https://hooks.example/' . \str_repeat('a', Webhooks::MAX_URL_LENGTH - \strlen('https://hooks.example/') + 1)],
            'http with insecure scheme case' => ['HTTP://hooks.example/a'],
        ];
    }

    #[DataProvider('moreBadUrlProvider')]
    public function testMoreBadUrlsAreRejectedBeforeSending(string $url): void
    {
        try
        {
            Webhooks::set(self::TOKEN, ['https://hooks.example/ok', $url]);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests, 'one bad URL must stop the whole list');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function goodUrlProvider(): array
    {
        return [
            'upper-case scheme' => ['HTTPS://hooks.example/a'],
            'port' => ['https://hooks.example:8443/a'],
            'IPv6 literal' => ['https://[2001:db8::1]/a'],
            'query and fragment' => ['https://hooks.example/a?x=1&y=2#z'],
            'exactly the limit' => ['https://hooks.example/' . \str_repeat('a', Webhooks::MAX_URL_LENGTH - \strlen('https://hooks.example/'))],
        ];
    }

    #[DataProvider('goodUrlProvider')]
    public function testGoodUrlsAreSentUnchanged(string $url): void
    {
        $this->assertSame($url, Webhooks::validate($url));

        $this->transport->queue(204);
        Webhooks::set(self::TOKEN, [$url]);
        $this->assertSame(['urls' => [$url]], $this->transport->lastRequest()['form']);
    }

    public function testHttpIsRejectedByAddWithoutOptIn(): void
    {
        try
        {
            Webhooks::add(self::TOKEN, 'http://hooks.example/a');
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertStringContainsString('allowInsecure', $e->getMessage());
            $this->assertSame([], $this->transport->requests);
        }

        $this->transport->queue(200, 'application/json', '[]')->queue(204);
        Webhooks::add(self::TOKEN, 'http://hooks.example/a', allowInsecure: true);
        $this->assertSame('urls%5B%5D=http%3A%2F%2Fhooks.example%2Fa', $this->sentBody());
    }

    public function testRemoveEmptyUrlIsRejectedBeforeSending(): void
    {
        try
        {
            Webhooks::remove(self::TOKEN, '');
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testRemoveTakesOnlyTheExactUrl(): void
    {
        $this->transport->queue(200, 'application/json', '[{"url":"https://hooks.example/a"},{"url":"https://hooks.example/a/b"},{"url":"https://hooks.example/a?x=1"}]')->queue(204);
        Webhooks::remove(self::TOKEN, 'https://hooks.example/a');
        $this->assertSame(['urls' => ['https://hooks.example/a/b', 'https://hooks.example/a?x=1']], $this->transport->lastRequest()['form']);
    }

    public function testNonStringUrlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Webhooks::set(self::TOKEN, self::untyped('["https://hooks.example/a", 1]'));
    }

    public function testNonListIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Webhooks::set(self::TOKEN, self::untyped('{"a":"https://hooks.example/a"}'));
    }

    /**
     * Hides a value's type from PHPStan, as an untyped caller would.
     */
    private static function untyped(string $json): mixed
    {
        return \json_decode($json, true);
    }
}
