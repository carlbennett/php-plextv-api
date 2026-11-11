<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Support;

use \CarlBennett\PlexTvAPI\Config;
use \PHPUnit\Framework\TestCase;

/**
 * A test that talks to a FakeTransport with a client identifier set, and restores Config afterwards.
 *
 * @phpstan-import-type Request from FakeTransport
 */
abstract class ApiTestCase extends TestCase
{
    /** A token used only by tests; assertions check that it never leaks. */
    protected const string TOKEN = 'secret-token-XYZ';

    protected FakeTransport $transport;

    protected function setUp(): void
    {
        Config::$client_id = 'test-client-id';
        $this->transport = FakeTransport::install();
    }

    protected function tearDown(): void
    {
        FakeTransport::uninstall();
        \CarlBennett\PlexTvAPI\Http\HttpRequest::$protocols = 'https';
        Config::$base_url = 'https://plex.tv';
        Config::$client_id = null;
        Config::$device_name = null;
        Config::$platform = 'PHP';
        Config::$product = 'php-plextv-api';
        Config::$version = Config::VERSION;
    }

    /**
     * Gets the value of a header that the last request sent.
     *
     * @param Request $request
     */
    protected static function header(array $request, string $name): ?string
    {
        foreach ($request['headers'] as $header)
        {
            [$key, $value] = \array_pad(\explode(':', $header, 2), 2, '');
            if (\strcasecmp(\trim($key), $name) === 0) return \trim($value);
        }

        return null;
    }

    /**
     * Asserts the method, path, and query of the last request, and that the token was sent only in its header.
     *
     * @param array<string, string> $query
     */
    protected function assertRequest(string $method, string $path, array $query = [], ?string $token = self::TOKEN): void
    {
        $request = $this->transport->lastRequest();
        $this->assertSame($method, $request['method']);
        $this->assertSame('https://plex.tv' . $path, \strtok($request['url'], '?'));

        \parse_str((string) \parse_url($request['url'], \PHP_URL_QUERY), $sent_query);
        $this->assertSame($query, $sent_query);
        $this->assertSame($token, self::header($request, 'X-Plex-Token'));
        $this->assertSame('test-client-id', self::header($request, 'X-Plex-Client-Identifier'));
        if ($token !== null)
            $this->assertStringNotContainsString($token, $request['url'] . \var_export($request['form'], true));
    }
}
