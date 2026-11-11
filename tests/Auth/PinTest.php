<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Auth;

use \CarlBennett\PlexTvAPI\Auth\Auth;
use \CarlBennett\PlexTvAPI\Auth\Pin;
use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\NotFoundException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class PinTest extends ApiTestCase
{
    private const string CODE = 'abcdefghijklmnopqrstuvwxy';

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function createdCodeProvider(): array
    {
        return ['200 OK' => [200], '201 Created' => [201]];
    }

    #[DataProvider('createdCodeProvider')]
    public function testCreatePin(int $status): void
    {
        $this->transport->queue($status, 'application/json; charset=utf-8', Fixture::read('auth/pin.json'));
        $pin = Auth::createPin();

        $this->assertRequest('POST', '/api/v2/pins', ['strong' => 'true'], null);
        $this->assertSame(123456789, $pin->getId());
        $this->assertSame(self::CODE, $pin->getCode());
        $this->assertSame('test-client-id', $pin->getClientIdentifier());
        $this->assertSame('php-plextv-api', $pin->getProduct());
        $this->assertFalse($pin->isTrusted());
        $this->assertFalse($pin->isNewRegistration());
        $this->assertSame('https://plex.tv/api/v2/pins/qr/' . self::CODE, $pin->getQr());
        $this->assertSame('Austin', $pin->getLocation()['city'] ?? null);
        $this->assertSame(1800, $pin->getExpiresIn());
        $this->assertSame('2026-11-11T12:00:00+00:00', $pin->getCreatedAt()?->format(\DATE_ATOM));
        $this->assertSame('2026-11-11T12:30:00+00:00', $pin->getExpiresAt()?->format(\DATE_ATOM));
        $this->assertFalse($pin->isAuthorized());
        $this->assertNull($pin->getAuthToken());
    }

    public function testCreateWeakPinOmitsStrong(): void
    {
        $this->transport->queue(201, 'application/json', Fixture::read('auth/pin.json'));
        Auth::createPin(false);
        $this->assertRequest('POST', '/api/v2/pins', [], null);
    }

    public function testCreatePinRequiresClientId(): void
    {
        Config::$client_id = null;
        try
        {
            Auth::createPin();
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringContainsString('Config::$client_id must be set', $e->getMessage());
            $this->assertSame([], $this->transport->requests);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function badPinReplyProvider(): array
    {
        return [
            'no code' => ['{"id":1}', 'Pin is missing its code attribute'],
            'no id' => ['{"code":"abc"}', 'Pin is missing its id attribute'],
            'fractional id' => ['{"id":"12.5","code":"abc"}', 'Pin has a non-numeric id attribute'],
            'malformed' => ['{"id":', 'POST /api/v2/pins: malformed JSON response'],
        ];
    }

    #[DataProvider('badPinReplyProvider')]
    public function testCreatePinWithBadReplyThrows(string $body, string $message): void
    {
        $this->transport->queue(201, 'application/json', $body);
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage($message);
        Auth::createPin();
    }

    public function testCheckPinBeforeSignIn(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('auth/pin.json'));
        $pin = Auth::checkPin(123456789, self::CODE);

        $this->assertRequest('GET', '/api/v2/pins/123456789', ['code' => self::CODE], null);
        $this->assertFalse($pin->isAuthorized());
    }

    public function testCheckPinDoesNotFollowRedirectsOrExposeTheCode(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('auth/pin.json'));
        Auth::checkPin(123456789, self::CODE);
        $this->assertTrue($this->transport->lastRequest()['redact_query']);

        $this->transport->queue(200, 'application/json', '{}');
        $reply = \CarlBennett\PlexTvAPI\Internal\PlexRequest::send('GET', '/api/v2/pins/{id}', null, ['code' => self::CODE], pathParams: ['id' => 1], redactQuery: true);
        $this->assertSame('https://plex.tv/api/v2/pins/1?[redacted]', $reply['url']);
    }

    public function testCreatePinFollowsTheNormalPolicy(): void
    {
        $this->transport->queue(201, 'application/json', Fixture::read('auth/pin.json'));
        Auth::createPin();
        $this->assertFalse($this->transport->lastRequest()['redact_query']);
    }

    public function testCheckPinAfterSignIn(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('auth/pin-authorized.json'));
        $pin = Auth::checkPin(123456789, self::CODE);

        $this->assertTrue($pin->isAuthorized());
        $this->assertSame(self::TOKEN, $pin->getAuthToken()?->reveal());
    }

    public function testCodeIsLeftOutOfJsonAndDumps(): void
    {
        $pin = new Pin(\json_decode(Fixture::read('auth/pin.json'), true, 8, \JSON_THROW_ON_ERROR));
        $this->assertSame(self::CODE, $pin->getCode());
        $this->assertArrayNotHasKey('code', $pin->jsonSerialize());

        \ob_start();
        \var_dump($pin);
        $dump = (string) \ob_get_clean();
        $this->assertStringNotContainsString(self::CODE, (string) \json_encode($pin));
        $this->assertStringNotContainsString(self::CODE, \print_r($pin, true));
        $this->assertStringNotContainsString(self::CODE, $dump);
    }

    public function testAuthTokenNeverLeaks(): void
    {
        $this->transport->queue(200, 'application/json', Fixture::read('auth/pin-authorized.json'));
        $pin = Auth::checkPin(123456789, self::CODE);

        $json = (string) \json_encode($pin, \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('authToken', $json);
        $this->assertStringContainsString('"authorized":true', $json);
        $this->assertStringNotContainsString(self::TOKEN, SecretTest::dumps($pin));
        $this->assertStringContainsString('[redacted]', \print_r($pin, true));
    }

    public function testUnknownOrExpiredPinIsNotFound(): void
    {
        $this->transport->queue(404, 'application/json', '{"errors":[{"code":1020,"message":"Code not found or expired"}]}');
        $this->expectException(NotFoundException::class);
        Auth::checkPin(123456789, self::CODE);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function badCheckArgumentProvider(): array
    {
        return [
            'zero id' => [0, self::CODE],
            'negative id' => [-1, self::CODE],
            'empty code' => [1, ''],
            'code with slash' => [1, 'a/b'],
            'code with query' => [1, 'a&strong=false'],
        ];
    }

    #[DataProvider('badCheckArgumentProvider')]
    public function testCheckPinRejectsBadArgumentsBeforeSending(int $id, string $code): void
    {
        try
        {
            Auth::checkPin($id, $code);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertSame([], $this->transport->requests);
            if ($code !== '') $this->assertStringNotContainsString($code, $e->getMessage());
        }
    }

    public function testIsExpiredWithAnInjectedClock(): void
    {
        $pin = new Pin(\json_decode(Fixture::read('auth/pin.json'), true, 8, \JSON_THROW_ON_ERROR));
        $this->assertFalse($pin->isExpired(self::at('2026-11-11T12:29:59Z')));
        $this->assertTrue($pin->isExpired(self::at('2026-11-11T12:30:00Z')));
    }

    public function testExpiryFallsBackToCreatedAtPlusExpiresIn(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'createdAt' => '2026-11-11T12:00:00Z', 'expiresIn' => 900]);
        $this->assertSame('2026-11-11T12:15:00+00:00', $pin->getExpiresAt()?->format(\DATE_ATOM));
        $this->assertTrue($pin->isExpired(self::at('2026-11-11T12:15:00Z')));
    }

    public function testUnknownExpiryIsNotExpired(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc']);
        $this->assertNull($pin->getExpiresAt());
        $this->assertFalse($pin->isExpired(self::at('2100-01-01T00:00:00Z')));
    }

    public function testCheckPolls(): void
    {
        $pin = new Pin(\json_decode(Fixture::read('auth/pin.json'), true, 8, \JSON_THROW_ON_ERROR));
        $this->transport->queue(200, 'application/json', Fixture::read('auth/pin-authorized.json'));

        $checked = $pin->check(self::at('2026-11-11T12:10:00Z'));
        $this->assertTrue($checked->isAuthorized());
        $this->assertRequest('GET', '/api/v2/pins/123456789', ['code' => self::CODE], null);
    }

    public function testCheckRefusesToPollAnExpiredPin(): void
    {
        $pin = new Pin(\json_decode(Fixture::read('auth/pin.json'), true, 8, \JSON_THROW_ON_ERROR));

        try
        {
            $pin->check(self::at('2026-11-11T12:31:00Z'));
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringContainsString('the PIN has expired', $e->getMessage());
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testInteractiveAuthUrlRequiresClientId(): void
    {
        Config::$client_id = null;
        $this->expectException(PlexTvAPIException::class);
        Auth::getInteractiveAuthUrl(new Pin(['id' => 1, 'code' => 'abc']), 'https://example.com/plex/auth');
    }

    public function testExpiresAtAcceptsUnixTime(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'expiresAt' => 1700000000]);
        $this->assertSame('2023-11-14T22:13:20+00:00', $pin->getExpiresAt()?->format(\DATE_ATOM));
        $this->assertSame('2023-11-14T22:13:20+00:00', $pin->jsonSerialize()['expiresAt']);
    }

    public function testExpiresAtWinsOverCreatedAtPlusExpiresIn(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'createdAt' => '2026-11-11T12:00:00Z', 'expiresIn' => 60, 'expiresAt' => '2026-11-11T12:30:00Z']);
        $this->assertSame('2026-11-11T12:30:00+00:00', $pin->getExpiresAt()?->format(\DATE_ATOM));
        $this->assertSame(60, $pin->getExpiresIn());
        $this->assertFalse($pin->isExpired(self::at('2026-11-11T12:01:00Z')));
    }

    public function testExpiresInAloneIsNotAnExpiry(): void
    {
        // without createdAt there is no reference point, so the PIN is not treated as expired
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'expiresIn' => 0]);
        $this->assertNull($pin->getExpiresAt());
        $this->assertFalse($pin->isExpired(self::at('2100-01-01T00:00:00Z')));
    }

    public function testIsExpiredComparesInstantsAcrossTimeZones(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'expiresAt' => '2026-11-11T12:30:00Z']);
        $this->assertFalse($pin->isExpired(new \DateTimeImmutable('2026-11-11T07:29:59-05:00')));
        $this->assertTrue($pin->isExpired(new \DateTimeImmutable('2026-11-11T07:30:00-05:00')));
        $this->assertTrue($pin->isExpired(new \DateTimeImmutable('2026-11-11T14:30:00+02:00')));
    }

    public function testIsExpiredDefaultsToTheCurrentTime(): void
    {
        $this->assertTrue((new Pin(['id' => 1, 'code' => 'abc', 'expiresAt' => '2000-01-01T00:00:00Z']))->isExpired());
        $this->assertFalse((new Pin(['id' => 1, 'code' => 'abc', 'expiresAt' => '2999-01-01T00:00:00Z']))->isExpired());
    }

    public function testCheckRefusesAnExpiredPinWithTheDefaultClock(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc', 'expiresAt' => '2000-01-01T00:00:00Z']);

        try
        {
            $pin->check();
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException)
        {
            $this->assertSame([], $this->transport->requests);
        }
    }

    public function testMinimalPinHasSafeDefaults(): void
    {
        $pin = new Pin(['id' => 1, 'code' => 'abc']);
        $this->assertFalse($pin->isAuthorized());
        $this->assertNull($pin->getAuthToken());
        $this->assertFalse($pin->isTrusted());
        $this->assertFalse($pin->isNewRegistration());
        $this->assertNull($pin->getQr());
        $this->assertNull($pin->getLocation());
        $this->assertSame('', $pin->getClientIdentifier());
    }
}
