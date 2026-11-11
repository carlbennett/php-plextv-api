<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Account;

use \CarlBennett\PlexTvAPI\Account\PrivacySettings;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class PrivacySettingsTest extends ApiTestCase
{
    public function testGet(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('account/privacy.json'));
        $settings = PrivacySettings::get(self::TOKEN);

        $this->assertRequest('GET', '/api/v2/user/privacy');
        $this->assertTrue($settings->getOptOutPlayback());
        $this->assertFalse($settings->getOptOutLibraryStats());
        $this->assertSame('{"optOutPlayback":true,"optOutLibraryStats":false}', \json_encode($settings));
    }

    public function testMissingFieldsAreFalse(): void
    {
        $this->transport->queue(200, 'application/json', '{}');
        $this->assertFalse(PrivacySettings::get(self::TOKEN)->getOptOutPlayback());
    }

    public function testNonBooleanThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"optOutPlayback":"yes"}');
        $this->expectException(UnexpectedResponseException::class);
        PrivacySettings::get(self::TOKEN);
    }

    /**
     * @return array<string, array{?bool, ?bool, string}>
     */
    public static function updateProvider(): array
    {
        return [
            'both' => [true, false, 'optOutPlayback=1&optOutLibraryStats=0'],
            'playback only' => [false, null, 'optOutPlayback=0'],
            'library stats only' => [null, true, 'optOutLibraryStats=1'],
        ];
    }

    #[DataProvider('updateProvider')]
    public function testUpdateSendsOnlyGivenFields(?bool $playback, ?bool $libraryStats, string $body): void
    {
        $this->transport->queue(204);
        PrivacySettings::update(self::TOKEN, $playback, $libraryStats);

        $this->assertRequest('PUT', '/api/v2/user/privacy');
        $request = $this->transport->lastRequest();
        $this->assertNotNull($request['form']);
        $this->assertSame($body, HttpRequest::encodeForm($request['form_mime_type'], $request['form']));
    }

    public function testUpdateWithNothingMakesNoRequest(): void
    {
        PrivacySettings::update(self::TOKEN);
        $this->assertSame([], $this->transport->requests);
    }
}
