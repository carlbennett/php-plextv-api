<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Internal;

use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Internal\Reply;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;
use \XMLReader;

class ReplyXmlTest extends TestCase
{
    private const string TOKEN = 'secret-token-XYZ';

    /**
     * @return list<string> The names of the elements read.
     */
    private static function read(string $body, string $charset = ''): array
    {
        $names = [];
        Reply::readXml($body, $charset, 'GET /x', function (XMLReader $xml) use (&$names): void {
            if ($xml->nodeType === XMLReader::ELEMENT) $names[] = $xml->name;
        });

        return $names;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function acceptedCharsetProvider(): array
    {
        return ['absent' => [''], 'utf-8' => ['utf-8'], 'UTF-8' => ['UTF-8'], 'utf8' => ['utf8'], 'us-ascii' => ['US-ASCII']];
    }

    #[DataProvider('acceptedCharsetProvider')]
    public function testUtf8CharsetsAreAccepted(string $charset): void
    {
        $this->assertSame(['MediaContainer', 'User'], self::read('<?xml version="1.0" encoding="UTF-8"?><MediaContainer><User/></MediaContainer>', $charset));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function rejectedEncodingProvider(): array
    {
        $doc = '<MediaContainer><User title="é"/></MediaContainer>';
        return [
            'UTF-16 charset' => [$doc, 'utf-16'],
            'Latin-1 charset' => [$doc, 'ISO-8859-1'],
            'unknown charset' => [$doc, 'x-made-up'],
            'charset with NUL' => [$doc, "utf-8\0"],
            'UTF-16LE body with BOM' => ["\xFF\xFE" . \mb_convert_encoding('<!DOCTYPE x><MediaContainer/>', 'UTF-16LE', 'UTF-8'), ''],
            'UTF-16BE body with BOM' => ["\xFE\xFF" . \mb_convert_encoding('<MediaContainer/>', 'UTF-16BE', 'UTF-8'), ''],
            'UTF-16 body without BOM' => [\mb_convert_encoding('<!DOCTYPE x [<!ENTITY e "x">]><MediaContainer/>', 'UTF-16LE', 'UTF-8'), ''],
            'UTF-16 declaration' => ['<?xml version="1.0" encoding="UTF-16"?>' . $doc, ''],
            'Latin-1 declaration' => ["<?xml version='1.0' encoding='ISO-8859-1'?>" . $doc, 'utf-8'],
        ];
    }

    #[DataProvider('rejectedEncodingProvider')]
    public function testOtherEncodingsAreRejected(string $body, string $charset): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('GET /x: XML response must be UTF-8');
        self::read($body, $charset);
    }

    public function testEmptyBodyIsAnUnexpectedResponse(): void
    {
        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('GET /x: cannot parse XML response');
        self::read('');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedProvider(): array
    {
        return [
            'unterminated attribute' => ['<MediaContainer><User title="' . self::TOKEN],
            'mismatched tag' => ['<MediaContainer><' . self::TOKEN . '></User></MediaContainer>'],
            'undefined entity' => ['<MediaContainer><User title="&' . self::TOKEN . ';"/></MediaContainer>'],
            'attribute without a value' => ['<MediaContainer><User ' . self::TOKEN . '/></MediaContainer>'],
        ];
    }

    #[DataProvider('malformedProvider')]
    public function testMalformedXmlMessagesDoNotQuoteTheBody(string $body): void
    {
        try
        {
            self::read($body);
            $this->fail('expected an exception');
        }
        catch (UnexpectedResponseException $e)
        {
            $this->assertMatchesRegularExpression('/^GET \/x: malformed XML response at line \d+, column \d+$/', $e->getMessage());
            $this->assertStringNotContainsString('secret-token', (string) $e);
            $this->assertStringNotContainsString('secret-token', \CarlBennett\PlexTvAPI\Tests\SecurityTest::libraryTrace($e));
        }
    }
}
