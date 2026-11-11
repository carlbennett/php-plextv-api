<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Account\Account;
use \CarlBennett\PlexTvAPI\Account\PrivacySettings;
use \CarlBennett\PlexTvAPI\Account\Webhooks;
use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Devices\Device;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Home\HomeUser;
use \CarlBennett\PlexTvAPI\Resources\Resource;
use \CarlBennett\PlexTvAPI\Server\ClaimToken;
use \CarlBennett\PlexTvAPI\Sharing\LibrarySection;
use \CarlBennett\PlexTvAPI\Sharing\ServerUser;
use \CarlBennett\PlexTvAPI\Sharing\SharedServer;
use \CarlBennett\PlexTvAPI\Sharing\User;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs every public method that takes a token, and checks that the token travels only in the X-Plex-Token header
 * and never reaches a URL, a form body, a reply, or an exception.
 */
class TokenPlacementTest extends ApiTestCase
{
    /**
     * @return array<string, array{\Closure(string): mixed, string, string}> The call, and the MIME type and body of
     *     a successful reply.
     */
    public static function tokenMethodProvider(): array
    {
        return [
            'Account\Account::get' => [fn (#[\SensitiveParameter] string $token) => Account::get($token), 'application/json', Fixture::read('account/user.json')],
            'Account\PrivacySettings::get' => [fn (#[\SensitiveParameter] string $token) => PrivacySettings::get($token), 'application/json', '{"optOutPlayback":false}'],
            'Account\PrivacySettings::update' => [fn (#[\SensitiveParameter] string $token) => PrivacySettings::update($token, true, false), 'application/json', '{}'],
            'Account\Webhooks::get' => [fn (#[\SensitiveParameter] string $token) => Webhooks::get($token), 'application/json', '[{"url":"https://hooks.example/a"}]'],
            'Account\Webhooks::set' => [fn (#[\SensitiveParameter] string $token) => Webhooks::set($token, ['https://hooks.example/a']), 'application/json', '{}'],
            'Account\Webhooks::add' => [fn (#[\SensitiveParameter] string $token) => Webhooks::add($token, 'https://hooks.example/a'), 'application/json', '[{"url":"https://hooks.example/a"}]'],
            'Account\Webhooks::remove' => [fn (#[\SensitiveParameter] string $token) => Webhooks::remove($token, 'https://hooks.example/b'), 'application/json', '[{"url":"https://hooks.example/a"}]'],
            'Auth::verifyUserAccessToken' => [fn (#[\SensitiveParameter] string $token) => Auth::verifyUserAccessToken($token), 'application/json', '{}'],
            'Devices\Device::getDevices' => [fn (#[\SensitiveParameter] string $token) => Device::getDevices($token), 'application/json', Fixture::read('devices/devices.json')],
            'Devices\Device::delete' => [fn (#[\SensitiveParameter] string $token) => Device::delete($token, 1), 'application/json', '{}'],
            'Home\HomeUser::getHomeUsers' => [fn (#[\SensitiveParameter] string $token) => HomeUser::getHomeUsers($token), 'application/json', Fixture::read('home/users.json')],
            'Home\HomeUser::switchUser' => [fn (#[\SensitiveParameter] string $token) => HomeUser::switchUser($token, 'bbbbbbbbbbbbbbbb', '4821'), 'application/json', Fixture::read('home/switch.json')],
            'Resources\Resource::getResources' => [fn (#[\SensitiveParameter] string $token) => Resource::getResources($token), 'application/json', Fixture::read('resources/resources.json')],
            'Resources\Resource::getServers' => [fn (#[\SensitiveParameter] string $token) => Resource::getServers($token), 'application/json', Fixture::read('resources/resources.json')],
            'Server\ClaimToken::get' => [fn (#[\SensitiveParameter] string $token) => ClaimToken::get($token), 'application/json', '{"token":"claim-abc"}'],
            'Sharing\LibrarySection::getSections' => [fn (#[\SensitiveParameter] string $token) => LibrarySection::getSections($token, 'abc'), 'application/xml', Fixture::read('sharing/server.xml')],
            'Sharing\ServerUser::getServerUsers' => [fn (#[\SensitiveParameter] string $token) => ServerUser::getServerUsers($token), 'application/json', Fixture::read('sharing/server-users.json')],
            'Sharing\SharedServer::getSharedServers' => [fn (#[\SensitiveParameter] string $token) => SharedServer::getSharedServers($token, 'abc'), 'application/xml', Fixture::read('sharing/shared-servers.xml')],
            'Sharing\SharedServer::invite' => [fn (#[\SensitiveParameter] string $token) => SharedServer::invite($token, 'abc', 'dave', [1]), 'application/xml', Fixture::read('sharing/shared-server-invite.xml')],
            'Sharing\SharedServer::update' => [fn (#[\SensitiveParameter] string $token) => SharedServer::update($token, 'abc', 1, [1]), 'application/xml', '<MediaContainer/>'],
            'Sharing\SharedServer::remove' => [fn (#[\SensitiveParameter] string $token) => SharedServer::remove($token, 'abc', 1), 'application/xml', '<MediaContainer/>'],
            'Sharing\User::getUsers' => [fn (#[\SensitiveParameter] string $token) => User::getUsers($token), 'application/xml', Fixture::read('sharing/users.xml')],
        ];
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('tokenMethodProvider')]
    public function testTokenIsOnlyInTheHeader(\Closure $call, string $mime_type, string $body): void
    {
        $this->transport->queue(200, $mime_type, $body);
        $result = $call(self::TOKEN);

        $request = $this->transport->lastRequest();
        $this->assertSame(self::TOKEN, self::header($request, 'X-Plex-Token'));
        $this->assertStringNotContainsString(self::TOKEN, $request['url']);
        $this->assertStringNotContainsString(self::TOKEN, \var_export($request['form'], true));
        $this->assertStringNotContainsString(self::TOKEN, \print_r($result, true));
        $this->assertStringNotContainsString(self::TOKEN, (string) \json_encode($result));
    }

    /**
     * @return array<string, array{\Closure(string): mixed, int}>
     */
    public static function tokenMethodErrorProvider(): array
    {
        $cases = [];
        foreach (self::tokenMethodProvider() as $name => [$call])
        {
            foreach ([404, 410, 429, 500] as $code)
                $cases[\sprintf('%s HTTP %d', $name, $code)] = [$call, $code];
        }

        return $cases;
    }

    /**
     * @param \Closure(string): mixed $call
     */
    #[DataProvider('tokenMethodErrorProvider')]
    public function testTokenIsAbsentFromExceptions(\Closure $call, int $code): void
    {
        $this->transport->queue($code, 'application/json', '{"authToken":"' . self::TOKEN . '"}');

        try
        {
            $call(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
        }
    }
}
