<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Devices\Device;
use \CarlBennett\PlexTvAPI\Home\HomeUser;
use \CarlBennett\PlexTvAPI\Sharing\LibrarySection;
use \CarlBennett\PlexTvAPI\Sharing\SharedServer;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

/**
 * Feeds unsafe values to every public method that puts a caller's value into a request path, and checks that each
 * one is refused before anything is sent and that the message does not echo the value.
 */
class PathInjectionTest extends ApiTestCase
{
    /**
     * @return array<string, \Closure(string): mixed> Calls that put a string argument into a path segment.
     */
    private static function stringPathMethods(): array
    {
        $t = self::TOKEN;
        return [
            'LibrarySection::getSections machineId' => fn (string $v) => LibrarySection::getSections($t, $v),
            'SharedServer::getSharedServers machineId' => fn (string $v) => SharedServer::getSharedServers($t, $v),
            'SharedServer::invite machineId' => fn (string $v) => SharedServer::invite($t, $v, 'dave', [1]),
            'SharedServer::update machineId' => fn (string $v) => SharedServer::update($t, $v, 1, [1]),
            'SharedServer::remove machineId' => fn (string $v) => SharedServer::remove($t, $v, 1),
            'HomeUser::switchUser uuid' => fn (string $v) => HomeUser::switchUser($t, $v),
            'HomeUser::switchUser uuid with PIN' => fn (string $v) => HomeUser::switchUser($t, $v, '1234'),
            'Auth::checkPin code' => fn (string $v) => Auth::checkPin(1, $v),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function unsafeValues(): array
    {
        return [
            'traversal' => '../users',
            'encoded traversal' => '%2e%2e',
            'dot' => '.',
            'dot-dot' => '..',
            'slash' => 'a/b',
            'encoded slash' => '%2F',
            'backslash' => 'a\\b',
            'query' => 'a?x=1',
            'fragment' => 'a#b',
            'ampersand' => 'a&strong=false',
            'NUL' => "a\0",
            'CRLF' => "a\r\nX-Plex-Token: x",
            'space' => 'a b',
            'empty' => '',
            'unicode' => "caf\u{e9}",
            'too long' => \str_repeat('a', 129),
        ];
    }

    /**
     * @return array<string, array{\Closure(string): mixed, string}>
     */
    public static function unsafeStringProvider(): array
    {
        $cases = [];
        foreach (self::stringPathMethods() as $method => $call)
        {
            foreach (self::unsafeValues() as $label => $value)
                $cases[\sprintf('%s: %s', $method, $label)] = [$call, $value];
        }

        return $cases;
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('unsafeStringProvider')]
    public function testUnsafeStringIsRejectedBeforeSending(\Closure $call, string $value): void
    {
        try
        {
            $call($value);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertSame([], $this->transport->requests);
            if (\strlen($value) > 2) $this->assertStringNotContainsString($value, $e->getMessage());
        }
    }

    /**
     * @return array<string, array{\Closure(int): mixed, int}>
     */
    public static function unsafeIntProvider(): array
    {
        $t = self::TOKEN;
        $methods = [
            'Device::delete id' => fn (int $v) => Device::delete($t, $v),
            'SharedServer::update id' => fn (int $v) => SharedServer::update($t, 'abc123', $v, [1]),
            'SharedServer::remove id' => fn (int $v) => SharedServer::remove($t, 'abc123', $v),
            'SharedServer::invite section id' => fn (int $v) => SharedServer::invite($t, 'abc123', 'dave', [$v]),
            'SharedServer::update section id' => fn (int $v) => SharedServer::update($t, 'abc123', 1, [1, $v]),
            'Auth::checkPin id' => fn (int $v) => Auth::checkPin($v, 'abcdef'),
        ];

        $cases = [];
        foreach ($methods as $method => $call)
        {
            foreach (['zero' => 0, 'negative' => -1, 'minimum' => \PHP_INT_MIN] as $label => $value)
                $cases[\sprintf('%s: %s', $method, $label)] = [$call, $value];
        }

        return $cases;
    }

    /**
     * @param \Closure(int): mixed $call
     */
    #[DataProvider('unsafeIntProvider')]
    public function testNonPositiveIdIsRejectedBeforeSending(\Closure $call, int $value): void
    {
        try
        {
            $call($value);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    /**
     * @return array<string, array{\Closure(): mixed, string, string, string}> The call, the reply MIME type and body,
     *     and the path it must request.
     */
    public static function boundaryValueProvider(): array
    {
        $t = self::TOKEN;
        $long = \str_repeat('a', 127) . 'Z';
        return [
            'machineId of 128 characters' => [fn () => LibrarySection::getSections($t, $long), 'application/xml', '<MediaContainer/>', '/api/servers/' . $long],
            'machineId with "_" and "-"' => [fn () => SharedServer::getSharedServers($t, 'a_b-C9'), 'application/xml', '<MediaContainer/>', '/api/servers/a_b-C9/shared_servers'],
            'largest share id' => [fn () => SharedServer::remove($t, 'abc123', \PHP_INT_MAX), 'application/xml', '', '/api/servers/abc123/shared_servers/' . \PHP_INT_MAX],
            'largest device id' => [fn () => Device::delete($t, \PHP_INT_MAX), 'application/json', '', '/api/v2/devices/' . \PHP_INT_MAX],
            'single-character uuid' => [fn () => HomeUser::switchUser($t, 'a'), 'application/json', '{"authToken":"x"}', '/api/v2/home/users/a/switch'],
        ];
    }

    /**
     * @param \Closure(): mixed $call
     */
    #[DataProvider('boundaryValueProvider')]
    public function testBoundaryValuesAreSentVerbatim(\Closure $call, string $mime_type, string $body, string $path): void
    {
        $this->transport->queue(200, $mime_type, $body);
        $call();

        $request = $this->transport->lastRequest();
        $this->assertSame('https://plex.tv' . $path, \strtok($request['url'], '?'));
    }
}
