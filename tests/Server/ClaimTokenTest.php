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
}
