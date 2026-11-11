<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Support;

/**
 * Reads recorded or hand-written API replies from tests/fixtures.
 */
final class Fixture
{
    private function __construct() {}

    /**
     * @param string $name The path relative to tests/fixtures, such as "sharing/users.xml".
     */
    public static function read(string $name): string
    {
        $contents = \file_get_contents(\dirname(__DIR__) . '/fixtures/' . $name);
        if ($contents === false)
            throw new \RuntimeException(\sprintf('cannot read fixture %s', $name));

        return $contents;
    }
}
