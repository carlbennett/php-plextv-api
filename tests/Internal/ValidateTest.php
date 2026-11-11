<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Internal;

use \CarlBennett\PlexTvAPI\Internal\Validate;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;

class ValidateTest extends TestCase
{
    public function testValidValues(): void
    {
        $this->assertSame('fedcba9876543210', Validate::identifier('fedcba9876543210', 'id'));
        $this->assertSame('a_b-C9', Validate::identifier('a_b-C9', 'id'));
        $this->assertSame(\str_repeat('a', 128), Validate::identifier(\str_repeat('a', 128), 'id'));
        $this->assertSame(1, Validate::positiveId(1, 'id'));
        $this->assertSame('0000', Validate::homePin('0000'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badIdentifierProvider(): array
    {
        return [
            'traversal' => ['../users'], 'slash' => ['a/b'], 'query' => ['a?x=1'], 'NUL' => ["a\0"], 'empty' => [''],
            'encoded dots' => ['%2e%2e'], 'encoded slash' => ['%2F'], 'dot' => ['.'], 'dot-dot' => ['..'], 'hash' => ['#'],
            'trailing newline' => ["abc\n"], 'too long' => [\str_repeat('a', 129)],
        ];
    }

    #[DataProvider('badIdentifierProvider')]
    public function testBadIdentifiersAreRejected(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('machine id must be 1 to 128');
        Validate::identifier($value, 'machine id');
    }

    /**
     * @return array<string, array{int}>
     */
    public static function badIdProvider(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'minimum' => [\PHP_INT_MIN]];
    }

    #[DataProvider('badIdProvider')]
    public function testNonPositiveIdsAreRejected(int $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('device id must be greater than zero');
        Validate::positiveId($value, 'device id');
    }

    public function testUrlReturnsSchemeAndHost(): void
    {
        $this->assertSame(['url' => 'HTTPS://Example.COM/x?y#z', 'scheme' => 'https', 'host' => 'example.com'], Validate::url('HTTPS://Example.COM/x?y#z', 'the URL', ['https']));
        $this->assertSame('::1', Validate::url('http://[::1]:8080', 'the URL', ['https'], ['http'])['host']);
    }

    /**
     * @return array<string, array{string, list<string>, list<string>, bool, bool, bool, string}>
     */
    public static function badUrlProvider(): array
    {
        return [
            'empty' => ['', ['https'], [], true, true, true, 'must be 1 to'],
            'space' => ['https://a.example/ b', ['https'], [], true, true, true, 'must be 1 to'],
            'no scheme' => ['//a.example/', ['https'], [], true, true, true, 'must be absolute'],
            'no host' => ['https:///x', ['https'], [], true, true, true, 'must be absolute'],
            'user info' => ['https://u@a.example/', ['https'], [], true, true, true, 'must be absolute'],
            'wrong scheme' => ['ftp://a.example/', ['https'], [], true, true, true, 'must use https'],
            'http off loopback' => ['http://a.example/', ['https'], ['http'], true, true, true, 'must use https (or http for localhost)'],
            'lookalike loopback' => ['http://localhost.example/', ['https'], ['http'], true, true, true, 'must use https'],
            'path' => ['https://a.example/x', ['https'], [], false, true, true, 'must not have a path'],
            'query' => ['https://a.example/?x', ['https'], [], true, false, true, 'must not have a query'],
            'fragment' => ['https://a.example/#x', ['https'], [], true, true, false, 'must not have a fragment'],
        ];
    }

    /**
     * @param list<string> $schemes
     * @param list<string> $loopback
     */
    #[DataProvider('badUrlProvider')]
    public function testBadUrlsAreRejected(string $url, array $schemes, array $loopback, bool $path, bool $query, bool $fragment, string $message): void
    {
        try
        {
            Validate::url($url, 'the URL', $schemes, $loopback, $path, $query, $fragment);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException $e)
        {
            $this->assertStringStartsWith('the URL ' . $message, $e->getMessage());
            if ($url !== '') $this->assertStringNotContainsString($url, $e->getMessage());
        }
    }

    public function testUrlLengthLimit(): void
    {
        $url = 'https://a.example/' . \str_repeat('a', 10);
        $this->assertSame($url, Validate::url($url, 'the URL', ['https'], maxLength: \strlen($url))['url']);
        $this->expectException(\InvalidArgumentException::class);
        Validate::url($url . 'a', 'the URL', ['https'], maxLength: \strlen($url));
    }
}
