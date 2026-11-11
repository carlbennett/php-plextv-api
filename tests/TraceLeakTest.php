<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Account\Account;
use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Devices\Device;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Home\HomeUser;
use \CarlBennett\PlexTvAPI\Resources\Resource;
use \CarlBennett\PlexTvAPI\Server\ClaimToken;
use \CarlBennett\PlexTvAPI\Sharing\ServerUser;
use \CarlBennett\PlexTvAPI\Sharing\SharedServer;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

/**
 * Replies that carry a token but fail to parse must not leave that token in the arguments recorded in the
 * exception's trace, which error trackers serialize (getTrace(), not just getTraceAsString()).
 */
class TraceLeakTest extends ApiTestCase
{
    private const string LEAKED = 'leaked-token-ABC';

    /**
     * @return array<string, array{\Closure(): mixed, string, string}> The call, and the MIME type and body of a reply
     *     that holds a token but makes the call throw.
     */
    public static function badReplyProvider(): array
    {
        $t = self::TOKEN;
        $leak = self::LEAKED;
        return [
            'account with a bad date' => [fn () => Account::get($t), 'application/json', '{"id":1,"uuid":"u","username":"a","title":"A","joinedAt":"soon","authToken":"' . $leak . '"}'],
            'account as a list' => [fn () => Account::get($t), 'application/json', '["' . $leak . '"]'],
            'account as HTML' => [fn () => Account::get($t), 'text/html', '<p>' . $leak . '</p>'],
            'PIN without code' => [fn () => Auth::checkPin(1, 'abc'), 'application/json', '{"id":1,"authToken":"' . $leak . '"}'],
            'resource without clientIdentifier' => [fn () => Resource::getResources($t), 'application/json', '[{"name":"x","accessToken":"' . $leak . '"}]'],
            'resource with a bad flag' => [fn () => Resource::getResources($t), 'application/json', '[{"name":"x","clientIdentifier":"c","owned":"yes","accessToken":"' . $leak . '"}]'],
            'shared server without id' => [fn () => SharedServer::getSharedServers($t, 'abc'), 'application/xml', '<MediaContainer><SharedServer accessToken="' . $leak . '"/></MediaContainer>'],
            'home user without uuid' => [fn () => HomeUser::getHomeUsers($t), 'application/json', '{"users":[{"id":1,"title":"A","authToken":"' . $leak . '"}]}'],
            'switch reply as a list' => [fn () => HomeUser::switchUser($t, 'abc'), 'application/json', '["' . $leak . '"]'],
            'device without id' => [fn () => Device::getDevices($t), 'application/json', '[{"clientIdentifier":"c","token":"' . $leak . '"}]'],
            'server user without id' => [fn () => ServerUser::getServerUsers($t), 'application/json', '[{"authToken":"' . $leak . '"}]'],
            'malformed claim token' => [fn () => ClaimToken::get($t), 'application/json', '{"token":"' . $leak . '"}'],
            'malformed JSON' => [fn () => Account::get($t), 'application/json', '{"authToken":"' . $leak . '",'],
        ];
    }

    /**
     * @param \Closure(): mixed $call
     */
    #[DataProvider('badReplyProvider')]
    public function testTokenIsAbsentFromTraceArguments(\Closure $call, string $mime_type, string $body): void
    {
        $this->transport->queue(200, $mime_type, $body);

        try
        {
            $call();
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $trace = SecurityTest::libraryTrace($e);
            $this->assertStringContainsString('SensitiveParameterValue', $trace, 'the trace keeps arguments, so this check is meaningful');
            $this->assertStringNotContainsString(self::LEAKED, $trace);
            $this->assertStringNotContainsString('secret-token', $trace);
            $this->assertStringNotContainsString(self::LEAKED, (string) $e);
        }
    }
}
