<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Account;

use \CarlBennett\PlexTvAPI\Account\Account;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Tests\Support\ApiTestCase;
use \CarlBennett\PlexTvAPI\Tests\Support\Fixture;
use \PHPUnit\Framework\Attributes\DataProvider;

class AccountTest extends ApiTestCase
{
    private function getAccount(string $fixture): Account
    {
        $this->transport->queue(200, 'application/json; charset=utf-8', Fixture::read($fixture));
        return Account::get(self::TOKEN);
    }

    public function testGetSendsTheDocumentedRequest(): void
    {
        $this->getAccount('account/user.json');
        $this->assertRequest('GET', '/api/v2/user', ['includeSubscriptions' => '1', 'includeProviders' => '1']);
        $this->assertSame('application/json', self::header($this->transport->lastRequest(), 'Accept'));
    }

    public function testGetParsesAFullReply(): void
    {
        $account = $this->getAccount('account/user.json');

        $this->assertSame(1001, $account->getId());
        $this->assertSame('0123456789abcdef', $account->getUuid());
        $this->assertSame('alice', $account->getUsername());
        $this->assertSame('Alice', $account->getTitle());
        $this->assertSame('Alice A.', $account->getFriendlyName());
        $this->assertSame('alice@example.com', $account->getEmail());
        $this->assertSame('https://plex.tv/users/0123456789abcdef/avatar?c=1', $account->getThumb());
        $this->assertSame('en', $account->getLocale());
        $this->assertSame('US', $account->getCountry());
        $this->assertTrue($account->isHome());
        $this->assertTrue($account->isHomeAdmin());
        $this->assertSame(3, $account->getHomeSize());
        $this->assertSame(15, $account->getMaxHomeSize());
        $this->assertTrue($account->isProtected());
        $this->assertFalse($account->isRestricted());
        $this->assertFalse($account->isGuest());
        $this->assertTrue($account->isTwoFactorEnabled());
        $this->assertSame('2016-01-01T00:00:00+00:00', $account->getJoinedAt()?->format(\DATE_ATOM));
        $this->assertSame(['all', 'android', 'ios'], $account->getEntitlements());
        $this->assertSame(['plexpass'], $account->getRoles());
        $this->assertTrue($account->hasPlexPass());

        $subscription = $account->getSubscription();
        $this->assertNotNull($subscription);
        $this->assertTrue($subscription->isActive());
        $this->assertSame('Active', $subscription->getStatus());
        $this->assertSame('lifetime', $subscription->getPlan());
        $this->assertSame('braintree', $subscription->getPaymentService());
        $this->assertSame('2016-01-01T00:00:00+00:00', $subscription->getSubscribedAt()?->format(\DATE_ATOM));
        $this->assertSame(['webhooks', 'sync', 'camera_upload'], $subscription->getFeatures());
    }

    public function testGetParsesAMinimalReply(): void
    {
        $account = $this->getAccount('account/user-minimal.json');

        $this->assertSame(1002, $account->getId());
        $this->assertSame('fedcba9876543210', $account->getUuid());
        $this->assertSame('bob', $account->getUsername());
        $this->assertSame('Bob', $account->getTitle());
        $this->assertNull($account->getEmail());
        $this->assertNull($account->getFriendlyName());
        $this->assertNull($account->getThumb());
        $this->assertNull($account->getJoinedAt());
        $this->assertNull($account->getSubscription());
        $this->assertFalse($account->hasPlexPass());
        $this->assertFalse($account->isHome());
        $this->assertSame(0, $account->getHomeSize());
        $this->assertSame([], $account->getEntitlements());
        $this->assertSame([], $account->getRoles());
    }

    public function testInactiveSubscriptionIsNotPlexPass(): void
    {
        $account = new Account(['id' => 1, 'uuid' => 'u', 'username' => 'a', 'title' => 'A', 'subscription' => ['active' => false, 'status' => 'Inactive']]);
        $this->assertFalse($account->hasPlexPass());
        $this->assertSame('Inactive', $account->getSubscription()?->getStatus());
    }

    public function testRolesMayBeNestedInAnObject(): void
    {
        $account = new Account(['id' => 1, 'uuid' => 'u', 'username' => 'a', 'title' => 'A', 'roles' => ['roles' => ['plexpass']]]);
        $this->assertSame(['plexpass'], $account->getRoles());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requiredFieldProvider(): array
    {
        return ['id' => ['id'], 'uuid' => ['uuid'], 'username' => ['username'], 'title' => ['title']];
    }

    #[DataProvider('requiredFieldProvider')]
    public function testMissingRequiredFieldThrows(string $field): void
    {
        $data = \json_decode(Fixture::read('account/user-minimal.json'), true, 8, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        unset($data[$field]);
        $this->transport->queue(200, 'application/json', (string) \json_encode($data));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage(\sprintf('Account is missing its %s attribute', $field));
        Account::get(self::TOKEN);
    }

    public function testListReplyThrows(): void
    {
        $this->transport->queue(200, 'application/json', '[]');
        $this->expectException(UnexpectedResponseException::class);
        Account::get(self::TOKEN);
    }

    public function testRejectedTokenThrows(): void
    {
        $this->transport->queue(401, 'application/json', '{"errors":[{"code":1001,"message":"User could not be authenticated"}]}');
        $this->expectException(UnauthorizedException::class);
        $this->expectExceptionMessage('GET /api/v2/user: unexpected HTTP response code: 401');
        Account::get(self::TOKEN);
    }

    public function testJsonSerializeRoundTripsWithoutTokens(): void
    {
        $json = (string) \json_encode($this->getAccount('account/user.json'), \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret-token', $json);
        $this->assertStringNotContainsString('authToken', $json);
        $this->assertStringNotContainsString('"pin"', $json);

        $decoded = \json_decode($json, true, 8, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);
        $this->assertSame(1001, $decoded['id']);
        $this->assertSame('2016-01-01T00:00:00+00:00', $decoded['joinedAt']);
        $this->assertSame(['active' => true, 'features' => ['webhooks', 'sync', 'camera_upload'], 'paymentService' => 'braintree',
            'plan' => 'lifetime', 'status' => 'Active', 'subscribedAt' => '2016-01-01T00:00:00+00:00'], $decoded['subscription']);
    }

    public function testDumpsDoNotHoldTheToken(): void
    {
        $account = $this->getAccount('account/user.json');
        \ob_start();
        \var_dump($account);
        $dump = (string) \ob_get_clean();

        $this->assertStringNotContainsString('secret-token', $dump);
        $this->assertStringNotContainsString('secret-token', \print_r($account, true));
        $this->assertStringNotContainsString('secret-token', \var_export($account, true));
    }
}
