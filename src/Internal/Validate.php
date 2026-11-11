<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Internal;

/**
 * Validates caller-supplied values before they reach a request. Messages name the parameter, never its value.
 *
 * @internal
 */
final class Validate
{
    private function __construct() {}

    /**
     * Checks an identifier used as a path segment, such as a machine identifier, client identifier, or Plex user uuid
     * (which is not an RFC 4122 UUID, but 16 or more hex digits).
     *
     * @return non-empty-string
     * @throws \InvalidArgumentException unless it is 1 to 128 letters, digits, "_", or "-".
     */
    public static function identifier(string $value, string $name): string
    {
        if (\preg_match('/^[A-Za-z0-9_-]{1,128}\z/', $value) !== 1)
            throw new \InvalidArgumentException(\sprintf('%s must be 1 to 128 letters, digits, "_", or "-"', $name));

        return $value;
    }

    /**
     * @return positive-int
     * @throws \InvalidArgumentException unless it is greater than zero.
     */
    public static function positiveId(int $value, string $name): int
    {
        if ($value <= 0)
            throw new \InvalidArgumentException(\sprintf('%s must be greater than zero', $name));

        return $value;
    }

    /**
     * Checks a Plex Home PIN.
     *
     * @return non-empty-string
     * @throws \InvalidArgumentException unless it is exactly four digits.
     */
    public static function homePin(#[\SensitiveParameter] string $pin): string
    {
        if (\preg_match('/^\d{4}\z/', $pin) !== 1)
            throw new \InvalidArgumentException('the PIN must be exactly four digits');

        return $pin;
    }
}
