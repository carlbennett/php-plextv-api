<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Config;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        Config::$client_id = null;
    }

    public function testVersionIsSemantic(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', Config::VERSION);
        $this->assertSame(Config::VERSION, Config::$version);
    }

    public function testUserAgentNamesTheVersion(): void
    {
        $this->assertStringContainsString('php-plextv-api/' . Config::VERSION . ' ', HttpRequest::$user_agent);
    }

    public function testChangelogTopReleaseIsTheVersion(): void
    {
        $changelog = \file_get_contents(\dirname(__DIR__) . '/CHANGELOG.md');
        $this->assertIsString($changelog);
        \preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $match);
        $this->assertSame(Config::VERSION, $match[1] ?? null);
    }

    public function testComposerAliasesMainToTheMajorVersion(): void
    {
        $composer = \json_decode((string) \file_get_contents(\dirname(__DIR__) . '/composer.json'), true, 16, \JSON_THROW_ON_ERROR);
        $this->assertIsArray($composer);
        $this->assertArrayNotHasKey('version', $composer);
        $this->assertSame(\explode('.', Config::VERSION)[0] . '.x-dev', $composer['extra']['branch-alias']['dev-main'] ?? null);
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function unsetClientIdProvider(): array
    {
        return ['null' => [null], 'empty' => ['']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unsetClientIdProvider')]
    public function testRequireClientIdThrowsWhenUnset(?string $client_id): void
    {
        Config::$client_id = $client_id;
        $this->expectException(PlexTvAPIException::class);
        $this->expectExceptionMessage('Config::$client_id must be set');
        Config::requireClientId();
    }

    public function testRequireClientIdReturnsIt(): void
    {
        Config::$client_id = 'abc';
        $this->assertSame('abc', Config::requireClientId());
    }
}
