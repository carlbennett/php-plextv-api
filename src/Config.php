<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI;

use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;

/**
 * How this library identifies itself to Plex.tv. Set these once, before making any request.
 */
final class Config
{
    /** The version of this library. */
    public const string VERSION = '1.0.0';

    /**
     * Identifies this instance of your app (X-Plex-Client-Identifier). Generate one with Auth::generateClientId(),
     * store it, and reuse it for every later request. It is not a secret, but it should not be guessable.
     */
    public static ?string $client_id = null;

    /** The name of your app (X-Plex-Product), shown to users in their list of authorized devices. */
    public static string $product = 'php-plextv-api';

    /** The version of your app (X-Plex-Version). */
    public static string $version = self::VERSION;

    /** The platform your app runs on (X-Plex-Platform). */
    public static string $platform = 'PHP';

    /** The name of the device your app runs on (X-Plex-Device-Name). When null, Config::$product is used. */
    public static ?string $device_name = null;

    /**
     * Where Plex.tv requests are sent. Only meant to be changed by tests: it must be https://plex.tv, or an http or
     * https URL of localhost, 127.0.0.1, or [::1]. Any other value makes requests throw before anything is sent.
     */
    public static string $base_url = 'https://plex.tv';

    private function __construct() {}

    /**
     * Gets the client identifier, which must be set before any request that sends a token or a PIN.
     *
     * @return string The value of Config::$client_id.
     * @throws PlexTvAPIException if Config::$client_id is not set.
     */
    public static function requireClientId(): string
    {
        if (self::$client_id === null || self::$client_id === '')
            throw new PlexTvAPIException('Config::$client_id must be set before making requests, see Auth::generateClientId()');

        return self::$client_id;
    }
}
