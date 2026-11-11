<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests;

use \CarlBennett\PlexTvAPI\Sharing\User;
use \CarlBennett\PlexTvAPI\Tests\Support\FakeTransport;
use \PHPUnit\Framework\Attributes\DataProvider;
use \PHPUnit\Framework\TestCase;

/**
 * Checks the whole of src/ for patterns that would leak or mishandle secrets.
 */
class SecurityTest extends TestCase
{
    private const SRC = __DIR__ . '/../src';

    protected function tearDown(): void
    {
        FakeTransport::uninstall();
    }

    /**
     * @return array<string, string> Each source file's contents, keyed by its path relative to src/.
     */
    private static function sources(): array
    {
        $sources = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file)
        {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') continue;
            $relative = \substr($file->getPathname(), \strlen(self::SRC) + 1);
            $sources[$relative] = (string) \file_get_contents($file->getPathname());
        }

        \ksort($sources);
        return $sources;
    }

    /**
     * @return list<class-string>
     */
    private static function classes(): array
    {
        $classes = [];
        foreach (\array_keys(self::sources()) as $relative)
        {
            $class = 'CarlBennett\\PlexTvAPI\\' . \str_replace('/', '\\', \substr($relative, 0, -4));
            if (\class_exists($class) || \interface_exists($class)) $classes[] = $class;
        }

        return $classes;
    }

    /**
     * Prints the arguments of the library's own frames in an exception's trace (and its previous exceptions'), the
     * way error trackers record them. Test-framework frames are left out, as they hold the whole test case.
     */
    public static function libraryTrace(\Throwable $e): string
    {
        $frames = [];
        for ($current = $e; $current !== null; $current = $current->getPrevious())
        {
            foreach ($current->getTrace() as $frame)
            {
                $class = $frame['class'] ?? '';
                if (\str_starts_with($class, 'CarlBennett\\PlexTvAPI\\') && !\str_starts_with($class, 'CarlBennett\\PlexTvAPI\\Tests\\'))
                    $frames[] = [$class . '::' . $frame['function'], $frame['args'] ?? []];
            }
        }

        return \print_r($frames, true);
    }

    public function testEverySourceFileIsAClass(): void
    {
        $this->assertCount(\count(self::sources()), self::classes());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenPatternProvider(): array
    {
        return [
            'token in a query string' => ['/X-Plex-Token=/i'],
            'token in a query array' => ['/[\'"](X-Plex-)?token[\'"]\s*=>/i'],
            'entity substitution' => ['/LIBXML_NOENT|LIBXML_DTDLOAD|LIBXML_DTDATTR|LIBXML_PARSEHUGE/'],
            'TLS peer verification off' => ['/SSL_VERIFYPEER\s*,\s*(false|0)\b/i'],
            'TLS host verification off' => ['/SSL_VERIFYHOST\s*,\s*(false|0|1)\b/i'],
            'unserialize' => ['/\bunserialize\s*\(/'],
            'extract' => ['/\bextract\s*\(/'],
        ];
    }

    #[DataProvider('forbiddenPatternProvider')]
    public function testSourceAvoids(string $pattern): void
    {
        foreach (self::sources() as $relative => $source)
            $this->assertDoesNotMatchRegularExpression($pattern, $source, $relative);
    }

    public function testTlsVerificationIsSetExplicitly(): void
    {
        $source = self::sources()['Http/HttpRequest.php'];
        $this->assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYPEER, true\)/', $source);
        $this->assertMatchesRegularExpression('/CURLOPT_SSL_VERIFYHOST, 2\)/', $source);
    }

    public function testSecretParametersAreSensitive(): void
    {
        $checked = 0;
        foreach (self::classes() as $class)
        {
            foreach ((new \ReflectionClass($class))->getMethods() as $method)
            {
                if ($method->getDeclaringClass()->getName() !== $class) continue;

                foreach ($method->getParameters() as $parameter)
                {
                    // secrets, and the raw payloads, URLs, and values that can carry them
                    if (\preg_match('/token|pin|password|secret|^(data|query|reply|body|form|value|url|visit)$/i', $parameter->getName()) !== 1) continue;

                    ++$checked;
                    $this->assertNotEmpty(
                        $parameter->getAttributes(\SensitiveParameter::class),
                        \sprintf('%s::%s() parameter $%s needs #[\SensitiveParameter]', $class, $method->getName(), $parameter->getName())
                    );
                }
            }
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function testTracesKeepArguments(): void
    {
        $this->assertSame('0', \ini_get('zend.exception_ignore_args'), 'phpunit.xml must keep arguments in traces');
    }

    public function testTokenIsAbsentFromTraceWhenTransportThrows(): void
    {
        \CarlBennett\PlexTvAPI\Http\HttpRequest::$handler = function (): never {
            throw new \RuntimeException('transport exploded');
        };

        try
        {
            User::getUsers('secret-token-XYZ');
            $this->fail('expected an exception');
        }
        catch (\RuntimeException $e)
        {
            $this->assertStringContainsString('getUsers', $e->getTraceAsString());
            $this->assertStringContainsString('SensitiveParameterValue', $e->getTraceAsString());
            $this->assertStringNotContainsString('secret-token', $e->getTraceAsString());
            $this->assertStringNotContainsString('secret-token', (string) $e);
        }
    }
}
