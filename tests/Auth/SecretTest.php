<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Auth;

use \CarlBennett\PlexTvAPI\Auth\Secret;
use \PHPUnit\Framework\TestCase;

class SecretTest extends TestCase
{
    private const string VALUE = 'secret-token-XYZ';

    /**
     * Every way a value is commonly dumped or logged.
     */
    public static function dumps(mixed $value): string
    {
        \ob_start();
        \var_dump($value);
        $var_dump = (string) \ob_get_clean();

        return \implode("\n", [
            $var_dump,
            \print_r($value, true),
            \var_export($value, true),
            (string) \json_encode($value),
            \print_r((array) $value, true),
            \var_export((array) $value, true),
        ]);
    }

    public function testRevealReturnsTheValue(): void
    {
        $secret = new Secret(self::VALUE);
        $this->assertSame(self::VALUE, $secret->reveal());
        $this->assertTrue($secret->equals(self::VALUE));
        $this->assertTrue($secret->equals(new Secret(self::VALUE)));
        $this->assertFalse($secret->equals('other'));
    }

    public function testDumpsAreRedacted(): void
    {
        $secret = new Secret(self::VALUE);
        $this->assertStringNotContainsString(self::VALUE, self::dumps($secret));
        $this->assertSame(Secret::REDACTED, (string) $secret);
        $this->assertSame('"[redacted]"', \json_encode($secret));
    }

    public function testCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);
        \serialize(new Secret(self::VALUE));
    }

    public function testCannotBeCloned(): void
    {
        $this->expectException(\Error::class);
        $secret = new Secret(self::VALUE);
        $clone = (fn () => clone $secret)();
        $this->assertNotSame($secret, $clone);
    }

    public function testEmptyValueIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Secret('');
    }

    public function testValuesAreIndependent(): void
    {
        $a = new Secret('a');
        $b = new Secret('b');
        unset($a);
        $this->assertSame('b', $b->reveal());
    }
}
