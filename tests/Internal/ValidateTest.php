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
}
