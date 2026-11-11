<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Server;

use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Server\ClaimToken;
use \CarlBennett\PlexTvAPI\Tests\Auth\SecretTest;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \PHPUnit\Framework\Attributes\DataProvider;

class ClaimTokenTest extends ApiTestCase
{
    private const string CLAIM = 'claim-AbC_12-xyz';

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    public function testGetWithDefaultExpiry(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $claim = ClaimToken::get(self::TOKEN, self::at('2026-11-11T12:00:00Z'));

        $this->assertRequest('GET', '/api/claim/token.json');
        $this->assertSame(self::CLAIM, $claim->getToken()->reveal());
        $this->assertSame('2026-11-11T12:04:00+00:00', $claim->getExpiresAt()->format(\DATE_ATOM));
        $this->assertFalse($claim->isExpired(self::at('2026-11-11T12:03:59Z')));
        $this->assertTrue($claim->isExpired(self::at('2026-11-11T12:04:00Z')));
    }

    public function testExpiryFromTheReply(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '","expiresAt":"2026-11-11T12:10:00Z"}');
        $claim = ClaimToken::get(self::TOKEN, self::at('2026-11-11T12:00:00Z'));
        $this->assertSame('2026-11-11T12:10:00+00:00', $claim->getExpiresAt()->format(\DATE_ATOM));
    }

    public function testExpiresInFromTheReply(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '","expiresIn":60}');
        $claim = ClaimToken::get(self::TOKEN, self::at('2026-11-11T12:00:00Z'));
        $this->assertSame('2026-11-11T12:01:00+00:00', $claim->getExpiresAt()->format(\DATE_ATOM));
    }

    public function testIsExpiredUsesTheClock(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $this->assertFalse(ClaimToken::get(self::TOKEN)->isExpired());
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $this->assertTrue(ClaimToken::get(self::TOKEN, self::at('2000-01-01T00:00:00Z'))->isExpired());
    }

    public function testTokenIsRedacted(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $claim = ClaimToken::get(self::TOKEN, self::at('2026-11-11T12:00:00Z'));

        $this->assertStringNotContainsString(self::CLAIM, SecretTest::dumps($claim));
        $this->assertSame('{"expiresAt":"2026-11-11T12:04:00+00:00"}', \json_encode($claim));
        $this->assertStringContainsString('[redacted]', \print_r($claim, true));
    }

    public function testCannotBeSerialized(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $claim = ClaimToken::get(self::TOKEN);
        $this->expectException(\LogicException::class);
        \serialize($claim);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badReplyProvider(): array
    {
        return [
            'missing token' => ['{}'],
            'empty token' => ['{"token":""}'],
            'wrong prefix' => ['{"token":"secret-token-XYZ"}'],
            'bad characters' => ['{"token":"claim-a/b"}'],
            'not text' => ['{"token":123}'],
            'list' => ['["claim-abc"]'],
        ];
    }

    #[DataProvider('badReplyProvider')]
    public function testBadRepliesThrow(string $body): void
    {
        $this->transport->queue(200, 'application/json', $body);

        try
        {
            ClaimToken::get(self::TOKEN);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertStringNotContainsString('secret-token', (string) $e);
        }
    }

    public function testRejectedTokenThrows(): void
    {
        $this->transport->queue(401, 'application/json', '{}');
        $this->expectException(UnauthorizedException::class);
        ClaimToken::get(self::TOKEN);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function expiryProvider(): array
    {
        return [
            'zero expiresIn uses the default' => ['{"token":"claim-abc","expiresIn":0}', '2026-11-11T12:04:00+00:00'],
            'negative expiresIn uses the default' => ['{"token":"claim-abc","expiresIn":-60}', '2026-11-11T12:04:00+00:00'],
            'null expiry uses the default' => ['{"token":"claim-abc","expiresAt":null,"expiresIn":null}', '2026-11-11T12:04:00+00:00'],
            'Unix expiresAt' => ['{"token":"claim-abc","expiresAt":1793707200}', '2026-11-03T12:00:00+00:00'],
            'expiresAt wins over expiresIn' => ['{"token":"claim-abc","expiresAt":"2026-11-11T12:10:00Z","expiresIn":60}', '2026-11-11T12:10:00+00:00'],
            'offset expiresAt is shown in UTC' => ['{"token":"claim-abc","expiresAt":"2026-11-11T14:10:00+02:00"}', '2026-11-11T12:10:00+00:00'],
        ];
    }

    #[DataProvider('expiryProvider')]
    public function testExpiry(string $body, string $expected): void
    {
        $this->transport->queue(200, 'application/json', $body);
        $claim = ClaimToken::get(self::TOKEN, self::at('2026-11-11T12:00:00Z'));
        $this->assertSame($expected, $claim->getExpiresAt()->format(\DATE_ATOM));
        $this->assertSame(['expiresAt' => $expected], $claim->jsonSerialize());
    }

    public function testClockInAnotherTimeZoneGivesAUtcExpiry(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '"}');
        $claim = ClaimToken::get(self::TOKEN, new \DateTimeImmutable('2026-11-11T17:00:00+05:00'));

        $this->assertSame('2026-11-11T12:04:00+00:00', $claim->getExpiresAt()->format(\DATE_ATOM));
        $this->assertFalse($claim->isExpired(new \DateTimeImmutable('2026-11-11T07:03:59-05:00')));
        $this->assertTrue($claim->isExpired(new \DateTimeImmutable('2026-11-11T07:04:00-05:00')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedClaimProvider(): array
    {
        return [
            'prefix only' => ['claim-'],
            'upper-case prefix' => ['CLAIM-abc'],
            'no prefix' => ['abc'],
            'trailing newline' => ["claim-abc\n"],
            'space' => ['claim-a b'],
            'dot' => ['claim-a.b'],
        ];
    }

    #[DataProvider('malformedClaimProvider')]
    public function testConstructorRejectsMalformedTokens(string $token): void
    {
        // the constructor checks a caller's value; get() reports the same problem in a reply as UnexpectedResponseException
        $this->expectException(\InvalidArgumentException::class);
        new ClaimToken(new \CarlBennett\PlexTvAPI\Auth\Secret($token), self::at('2026-11-11T12:04:00Z'));
    }

    public function testMalformedExpiryThrows(): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '","expiresAt":"soon"}');
        $this->expectException(UnexpectedResponseException::class);
        ClaimToken::get(self::TOKEN);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function excessiveExpiryProvider(): array
    {
        return [
            'expiresIn' => ['"expiresIn":999999999', '2026-11-11T13:00:00+00:00'],
            'expiresAt' => ['"expiresAt":"2099-01-01T00:00:00Z"', '2026-11-11T13:00:00+00:00'],
            'expiresAt within an hour' => ['"expiresAt":"2026-11-11T12:59:00Z"', '2026-11-11T12:59:00+00:00'],
            'expiresAt in the past' => ['"expiresAt":"2026-11-11T11:00:00Z"', '2026-11-11T11:00:00+00:00'],
        ];
    }

    #[DataProvider('excessiveExpiryProvider')]
    public function testExpiryFromTheReplyIsCappedAtAnHour(string $field, string $expected): void
    {
        $this->transport->queue(200, 'application/json', '{"token":"' . self::CLAIM . '",' . $field . '}');
        $now = self::at('2026-11-11T12:00:00Z');
        $claim = ClaimToken::get(self::TOKEN, $now);

        $this->assertSame($expected, $claim->getExpiresAt()->format(\DATE_ATOM));
        $this->assertTrue($claim->isExpired($now->modify('+3600 seconds')));
    }
}
