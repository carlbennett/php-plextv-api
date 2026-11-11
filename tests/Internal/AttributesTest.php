<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Internal;

use \CarlBennett\PlexTvAPI\Internal\Attributes;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;

class AttributesTest extends TestCase
{
    private Attributes $attributes;

    protected function setUp(): void
    {
        $this->attributes = new Attributes(['empty' => '', 'id' => '42', 'negative' => '-7', 'one' => '1', 'text' => 'hi', 'word' => 'abc', 'zero' => '0'], 'Thing');
    }

    public function testBool(): void
    {
        $this->assertTrue($this->attributes->bool('one'));
        $this->assertFalse($this->attributes->bool('zero'));
        $this->assertFalse($this->attributes->bool('empty'));
        $this->assertFalse($this->attributes->bool('missing'));
    }

    public function testInt(): void
    {
        $this->assertSame(42, $this->attributes->int('id'));
        $this->assertSame(-7, $this->attributes->int('negative'));
        $this->assertNull($this->attributes->nullableInt('empty'));
        $this->assertNull($this->attributes->nullableInt('missing'));
    }

    public function testMissingIntThrows(): void
    {
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Thing is missing its missing attribute');
        $this->attributes->int('missing');
    }

    public function testNonNumericIntThrows(): void
    {
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Thing has a non-numeric word attribute');
        $this->attributes->nullableInt('word');
    }

    public function testString(): void
    {
        $this->assertSame('hi', $this->attributes->string('text'));
        $this->assertSame('', $this->attributes->string('empty'));
        $this->assertNull($this->attributes->nullableString('empty'));
        $this->assertNull($this->attributes->nullableString('missing'));
    }

    public function testMissingStringThrows(): void
    {
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Thing is missing its missing attribute');
        $this->attributes->string('missing');
    }

    public function testBoolAcceptsJsonValues(): void
    {
        $attributes = new Attributes(['t' => true, 'f' => false, 'one' => 1, 'zero' => 0, 'null' => null], 'Thing');
        $this->assertTrue($attributes->bool('t'));
        $this->assertFalse($attributes->bool('f'));
        $this->assertTrue($attributes->bool('one'));
        $this->assertFalse($attributes->bool('zero'));
        $this->assertFalse($attributes->bool('null'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonBooleanProvider(): array
    {
        return ['word' => ['yes'], 'two' => [2], 'string two' => ['2'], 'true text' => ['true'], 'float' => [1.0], 'list' => [[1]]];
    }

    #[DataProvider('nonBooleanProvider')]
    public function testBoolRejectsOtherValues(mixed $value): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has a non-boolean flag attribute');
        (new Attributes(['flag' => $value], 'Thing'))->bool('flag');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function nonIntegerProvider(): array
    {
        return [
            'float' => [1.5],
            'whole float' => [2.0],
            'leading space' => [' 1'],
            'trailing newline' => ["1\n"],
            'fraction' => ['1.0'],
            'plus sign' => ['+1'],
            'bool' => [true],
        ];
    }

    #[DataProvider('nonIntegerProvider')]
    public function testIntRejectsNonIntegers(mixed $value): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has a non-numeric n attribute');
        (new Attributes(['n' => $value], 'Thing'))->nullableInt('n');
    }

    public function testIntAcceptsLeadingZeros(): void
    {
        $attributes = new Attributes(['a' => '007', 'b' => '-007', 'c' => '000', 'd' => '-0', 'e' => '00009223372036854775807'], 'Thing');
        $this->assertSame(7, $attributes->int('a'));
        $this->assertSame(-7, $attributes->int('b'));
        $this->assertSame(0, $attributes->int('c'));
        $this->assertSame(0, $attributes->int('d'));
        $this->assertSame(\PHP_INT_MAX, $attributes->int('e'));
    }

    public function testIntRejectsOverflow(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has an out-of-range n attribute');
        (new Attributes(['n' => '99999999999999999999999'], 'Thing'))->int('n');
    }

    public function testErrorsNameTheFieldNotTheValue(): void
    {
        try
        {
            (new Attributes(['n' => 'secret-token-XYZ'], 'Thing'))->int('n');
            $this->fail('expected an exception');
        }
        catch (PlexTvAPIException $e)
        {
            $this->assertStringNotContainsString('secret-token', $e->getMessage());
        }
    }

    public function testStringAcceptsIntegers(): void
    {
        $attributes = new Attributes(['n' => 42, 'list' => ['a']], 'Thing');
        $this->assertSame('42', $attributes->string('n'));
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has a non-text list attribute');
        $attributes->nullableString('list');
    }

    public function testNonEmptyString(): void
    {
        $this->assertSame('hi', $this->attributes->nonEmptyString('text'));
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing is missing its empty attribute');
        $this->attributes->nonEmptyString('empty');
    }

    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function dateTimeProvider(): array
    {
        return [
            'unix int' => [1767225600, '2026-01-01T00:00:00+00:00'],
            'unix string' => ['1767225600', '2026-01-01T00:00:00+00:00'],
            'ISO UTC' => ['2026-01-01T00:00:00Z', '2026-01-01T00:00:00+00:00'],
            'ISO offset' => ['2026-01-01T02:00:00+02:00', '2026-01-01T00:00:00+00:00'],
            'ISO fraction' => ['2026-01-01T00:00:00.123Z', '2026-01-01T00:00:00+00:00'],
            'null' => [null, null],
            'empty' => ['', null],
            'zero' => [0, null],
        ];
    }

    #[DataProvider('dateTimeProvider')]
    public function testNullableDateTime(mixed $value, ?string $expected): void
    {
        $date = (new Attributes(['at' => $value], 'Thing'))->nullableDateTime('at');
        $this->assertSame($expected, $date?->format(\DATE_ATOM));
        if ($date !== null) $this->assertSame('+00:00', $date->format('P'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badDateTimeProvider(): array
    {
        return ['relative' => ['tomorrow'], 'now' => ['now'], 'impossible' => ['2026-13-45T00:00:00Z'], 'float' => [1.5], 'list' => [[]]];
    }

    #[DataProvider('badDateTimeProvider')]
    public function testNullableDateTimeRejectsOtherText(mixed $value): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has an invalid date at attribute');
        (new Attributes(['at' => $value], 'Thing'))->nullableDateTime('at');
    }

    public function testLists(): void
    {
        $attributes = new Attributes(['strings' => ['a', 1, '', 'b'], 'objects' => [['id' => 1]], 'object' => ['id' => 1]], 'Thing');
        $this->assertSame(['a', 'b'], $attributes->stringList('strings'));
        $this->assertSame([], $attributes->stringList('missing'));
        $this->assertSame([['id' => 1]], $attributes->list('objects'));
        $this->assertSame(['id' => 1], $attributes->nullableObject('object'));
        $this->assertNull($attributes->nullableObject('missing'));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has a non-list object attribute');
        $attributes->list('object');
    }

    public function testNullableObjectRejectsLists(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Thing has a non-object objects attribute');
        (new Attributes(['objects' => [['id' => 1]]], 'Thing'))->nullableObject('objects');
    }
}
