# php-plextv-api
This is a PHP library framework for working with the [Plex.tv](https://plex.tv/)
API service.

## Requirements

- PHP 8.4 or newer (64-bit)
- The `curl` and `xmlreader` PHP extensions

## Install

Run: `composer require carlbennett/php-plextv-api`

## Usage

Set a client identifier before calling any method that talks to Plex.tv.
Generate it once and store it, then reuse it for every later request:

```php
use CarlBennett\PlexTvAPI\Auth\Auth;
use CarlBennett\PlexTvAPI\Config;
use CarlBennett\PlexTvAPI\Sharing\User;

Config::$client_id = $stored_client_id ?? Auth::generateClientId();
Config::$product = 'My App';
Auth::$forward_url_base = 'https://example.com';

// Step 1: request a PIN and send the user to Plex.tv to sign in.
[$pin_id, $pin_code] = Auth::generatePINCode();
$url = Auth::getInteractiveAuthUrl(Config::$client_id, $pin_code, Auth::getForwardUrl(), Config::$product);

// Step 2: once the user returns, exchange the PIN for an access token.
$token = Auth::verifyPINCode($pin_id, $pin_code);

// Later: check the token is still valid, and list shared users.
if ($token !== null && Auth::verifyUserAccessToken($token)) {
    $users = User::getUsers($token);
}
```

`Auth::getForwardUrl()` requires `Auth::$forward_url_base`, the absolute `https://`
URL of your app (e.g. `https://example.com`; `http://` is accepted only for
localhost). It never trusts the client-supplied `Host` header.

## Upgrading

See [UPGRADE.md](UPGRADE.md) and [CHANGELOG.md](CHANGELOG.md).

## Development

```sh
composer install
lib/bin/phpunit --testdox
lib/bin/phpstan analyse
```

CI runs the linter and tests on every supported PHP version (8.4 and 8.5), and
PHPStan at level 8, which checks the code against PHP 8.4. The linter fails on
deprecations as well as syntax errors. The linter and tests also run on nightly
PHP 8.6 and 8.7 builds as an early warning; those jobs may fail without failing
the run.
