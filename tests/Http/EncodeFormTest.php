<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Http;

use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;

/**
 * Checks how HttpRequest::encodeForm() turns a form into a request body, without a server.
 */
class EncodeFormTest extends TestCase
{
    /**
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function urlEncodedProvider(): array
    {
        return [
            'scalar fields' => ['', ['a' => 'x y', 'b' => 1, 'c' => true, 'd' => false], 'a=x+y&b=1&c=1&d=0'],
            'list of strings' => ['', ['urls' => ['https://a.example/?x=1&y=2', 'b']], 'urls%5B%5D=https%3A%2F%2Fa.example%2F%3Fx%3D1%26y%3D2&urls%5B%5D=b'],
            'list of booleans' => ['', ['f' => [true, false]], 'f%5B%5D=1&f%5B%5D=0'],
            'list of numbers' => ['', ['ids' => [1, 2.5]], 'ids%5B%5D=1&ids%5B%5D=2.5'],
            'empty list clears' => ['', ['urls' => []], 'urls%5B%5D='],
            'empty list among fields' => ['', ['a' => '1', 'urls' => [], 'b' => '2'], 'a=1&urls%5B%5D=&b=2'],
            'list with an empty string' => ['', ['urls' => ['']], 'urls%5B%5D='],
            'keyed array' => ['', ['s' => ['k' => 'v']], 's%5Bk%5D=v'],
            'nested list' => ['', ['n' => [[1]]], 'n%5B0%5D%5B0%5D=1'],
            'null field is left out' => ['', ['a' => null, 'b' => '1'], 'b=1'],
            'field name is encoded' => ['', ['a b&c' => ['x']], 'a+b%26c%5B%5D=x'],
            'explicit urlencoded type' => ['application/x-www-form-urlencoded; charset=utf-8', ['l' => ['x']], 'l%5B%5D=x'],
        ];
    }

    /**
     * @param array<string, mixed> $form
     */
    #[DataProvider('urlEncodedProvider')]
    public function testUrlEncoded(string $mime_type, array $form, string $expected): void
    {
        $this->assertSame($expected, HttpRequest::encodeForm($mime_type, $form));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function jsonTypeProvider(): array
    {
        return [
            'json' => ['application/json'],
            'json with charset' => ['application/json; charset=utf-8'],
            'upper case' => ['Application/JSON'],
            'structured suffix' => ['application/vnd.plex+json'],
        ];
    }

    #[DataProvider('jsonTypeProvider')]
    public function testJson(string $mime_type): void
    {
        $this->assertSame(
            '{"ids":[1,2],"url":"https://a.example/","ratio":1.0,"empty":[]}',
            HttpRequest::encodeForm($mime_type, ['ids' => [1, 2], 'url' => 'https://a.example/', 'ratio' => 1.0, 'empty' => []])
        );
    }

    public function testUnencodableJsonThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the request body cannot be encoded as JSON');
        HttpRequest::encodeForm('application/json', ['bad' => "\xB1\x31"]);
    }

    public function testUnencodableJsonFailsBeforeAnyTransport(): void
    {
        $transport = \CarlBennett\PlexTvAPI\Tests\Support\FakeTransport::install();
        try
        {
            HttpRequest::execute('POST', 'https://plex.invalid/', 'application/json', ['bad' => "\xB1\x31"]);
            $this->fail('expected an exception');
        }
        catch (\InvalidArgumentException)
        {
            $this->assertSame([], $transport->requests);
        }
        finally
        {
            \CarlBennett\PlexTvAPI\Tests\Support\FakeTransport::uninstall();
        }
    }
}
