# php-plextv-api
This is a PHP library for working with the [Plex.tv](https://plex.tv/) API
service: signing users in, reading their account, finding and connecting to
their servers, managing a Plex Home, sharing servers, and more.

## Requirements

- PHP 8.4 or newer (64-bit)
- The `curl` and `xmlreader` PHP extensions

## Install

Run: `composer require carlbennett/php-plextv-api`

## Usage

### Identify your app

Set a client identifier before calling any method that sends a token or a PIN.
Generate it once and store it, then reuse it for every later request. It is not
a secret, but it should not be guessable, which `Auth::generateClientId()` (a
random v4 UUID) ensures.

```php
use CarlBennett\PlexTvAPI\Auth\Auth;
use CarlBennett\PlexTvAPI\Config;

Config::$client_id = $stored_client_id ?? Auth::generateClientId();
Config::$product = 'My App';           // shown to users in their list of devices
Config::$version = '2.1.0';            // your app's version; defaults to this library's
Config::$device_name = 'Media Server'; // defaults to Config::$product
```

### Sign a user in

Create a PIN, send the user to Plex.tv, and poll the PIN until they have signed
in. `Auth::getForwardUrl()` requires `Auth::$forward_url_base`, the absolute
`https://` URL of your app (`http://` is accepted only for localhost); it never
trusts the client-supplied `Host` header.

```php
Auth::$forward_url_base = 'https://example.com';

$pin = Auth::createPin();
// store $pin->getId() and $pin->getCode() in the user's session, then:
header('Location: ' . Auth::getInteractiveAuthUrl($pin, Auth::getForwardUrl()));

// When the user comes back (or every few seconds until then):
$pin = Auth::checkPin($pin_id, $pin_code);
if ($pin->isAuthorized()) {
    $token = $pin->getAuthToken()->reveal();
} elseif ($pin->isExpired()) {
    // start again with Auth::createPin()
}
```

`Pin::check()` polls too, and refuses to poll a PIN that has expired.

Later, check that a stored token is still valid:

```php
if (!Auth::verifyUserAccessToken($token)) {
    // the token was revoked or has expired; sign the user in again
}
```

### Read the account

```php
use CarlBennett\PlexTvAPI\Account\Account;

$account = Account::get($token);
echo $account->getTitle(), $account->hasPlexPass() ? ' (Plex Pass)' : '';
```

### Find a server and connect to it

```php
use CarlBennett\PlexTvAPI\Resources\Resource;

foreach (Resource::getServers($token) as $server) {
    $connection = $server->getBestConnection(); // https only; null if there is none
    if ($connection !== null) {
        $url = $connection->getUri();
        $server_token = $server->getAccessToken()?->reveal(); // send only to $url, never to plex.tv
    }
}
```

`getBestConnection()` makes no network request. It prefers direct over relay
connections, local connections when you share the server's public address,
https, and IPv4. Plain http is never returned unless you pass
`allowInsecure: true`; pass `allowRelay: false` to leave relays out. For a
server you do not own, loopback, private, and link-local addresses are left out
unless you pass `allowPrivateAddresses: true`.

### Plex Home

```php
use CarlBennett\PlexTvAPI\Home\HomeUser;

foreach (HomeUser::getHomeUsers($token) as $member) {
    if ($member->getTitle() === 'Kids') {
        $kids_token = HomeUser::switchUser($token, $member->getUuid(), $member->isProtected() ? '1234' : null);
    }
}
```

The switched token is a `Secret`; your own token stays valid. A wrong PIN throws
`UnauthorizedException` and is never retried.

### Share a server

```php
use CarlBennett\PlexTvAPI\Sharing\LibrarySection;
use CarlBennett\PlexTvAPI\Sharing\SharedServer;
use CarlBennett\PlexTvAPI\Sharing\SharingSettings;

$machine_id = $server->getClientIdentifier();
$movies = array_filter(LibrarySection::getSections($token, $machine_id), fn ($s) => $s->getType() === 'movie');
$ids = array_values(array_map(fn ($s) => $s->getId(), $movies));

$share = SharedServer::invite($token, $machine_id, 'friend@example.com', $ids, new SharingSettings(allowSync: true));
SharedServer::update($token, $machine_id, $share->getId(), SharedServer::ALL_LIBRARIES);
SharedServer::remove($token, $machine_id, $share->getId());     // irreversible
```

An empty list of section ids is rejected rather than taken to mean every
library; pass `SharedServer::ALL_LIBRARIES` to share everything.

### Webhooks

```php
use CarlBennett\PlexTvAPI\Account\Webhooks;

Webhooks::add($token, 'https://example.com/plex-webhook'); // needs Plex Pass, else ForbiddenException
```

Webhook URLs must use https unless you pass `allowInsecure: true`, because Plex
sends account and server details to them.

Plex.tv only lets the whole list be replaced, so `add()` and `remove()` read the
list, change it, and write it back. Two changes made at the same time can
overwrite each other and lose one; serialize webhook changes for an account if
that matters. `remove()` of a URL the account does not have sends nothing.

## API coverage

| Area | Class | Methods | Endpoint | Auth |
|------|-------|---------|----------|------|
| Sign-in | `Auth\Auth` | `createPin()`, `checkPin()` | `POST /api/v2/pins`, `GET /api/v2/pins/{id}` | client id |
| Sign-in | `Auth\Auth` | `verifyUserAccessToken()` | `GET /api/v2/user` | user token |
| Account | `Account\Account` | `get()` | `GET /api/v2/user` | user token |
| Account | `Account\Webhooks` | `get()`, `set()`, `add()`, `remove()` | `/api/v2/user/webhooks` | user token, Plex Pass |
| Account | `Account\PrivacySettings` | `get()`, `update()` | `/api/v2/user/privacy` | user token |
| Resources | `Resources\Resource` | `getResources()`, `getServers()` | `GET /api/v2/resources` | user token |
| Plex Home | `Home\HomeUser` | `getHomeUsers()` | `GET /api/v2/home/users` | user token |
| Plex Home | `Home\HomeUser` | `switchUser()` | `POST /api/v2/home/users/{uuid}/switch` | user token |
| Sharing | `Sharing\User` | `getUsers()` | `GET /api/users` | user token |
| Sharing | `Sharing\LibrarySection` | `getSections()` | `GET /api/servers/{machineId}` | user token |
| Sharing | `Sharing\SharedServer` | `getSharedServers()`, `invite()`, `update()`, `remove()` | `/api/servers/{machineId}/shared_servers` | user token |
| Sharing | `Sharing\ServerUser` | `getServerUsers()` | `GET /api/v2/server/users` | server token |
| Devices | `Devices\Device` | `getDevices()`, `delete()` | `/api/v2/devices` | user token |
| Server | `Server\ClaimToken` | `get()` | `GET /api/claim/token.json` | user token |
| Info | `Info\GeoIp` | `get()` | `GET /api/v2/geoip` | none |
| Info | `Info\Feature` | `getFeatures()` | `GET /api/v2/features` | none |
| Info | `Info\ReleaseChannel` | `getReleaseChannels()` | `GET /api/v2/release_channels` | none |

## Errors

Every exception the library throws for a failed request extends
`Exceptions\PlexTvAPIException`:

```
PlexTvAPIException
├── TransportException            connection failed, timed out, or reply too large
├── UnexpectedResponseException   wrong Content-Type, bad JSON or XML, missing or invalid field
└── HttpException                 getStatusCode()
    ├── UnauthorizedException     401: token missing, invalid, or expired; wrong Home PIN
    ├── ForbiddenException        403: for example, Plex Pass required
    ├── NotFoundException         404
    ├── GoneException             410
    └── RateLimitedException      429: getRetryAfter() seconds, when Plex.tv says
```

Invalid arguments, such as a malformed machine identifier or a zero id, throw
PHP's `\InvalidArgumentException` before anything is sent. They are not
`PlexTvAPIException`s, because they are mistakes in the calling code; wrap calls
that take untrusted input in `catch (\InvalidArgumentException)` too.

## Security

- Tokens are sent only in the `X-Plex-Token` header, never in a URL or form
  body, and never appear in exception messages or stack traces.
- Tokens returned by the API are `Auth\Secret` objects: `print_r`, `var_dump`,
  `var_export`, string casts, and `json_encode` show `[redacted]`, and they
  cannot be serialized. Call `reveal()` only where the token is sent.
- Requests use https only, verify TLS, time out, cap reply bodies at 8 MiB, and
  never follow a redirect while carrying a token.
- XML with a DOCTYPE or in an encoding other than UTF-8 is rejected, and JSON is
  decoded with a depth limit.
- `jsonSerialize()` never includes a token, but may include email addresses,
  which are personal data.
- A PIN's code (and its QR URL, which contains it) is enough to collect the
  user's token until the PIN expires: it is left out of the PIN's JSON and
  dumps, and you should keep it out of logs too.
- `getBestConnection()` leaves out loopback, private, and link-local addresses
  for servers shared with the account, as their owner chooses the addresses.
  Pass `allowPrivateAddresses: true` only if you trust them. Host names other
  than plex.direct ones are not resolved, so they can still lead to a private
  address.
- `HttpRequest::$handler` replaces the transport and with it every protection
  above; it exists for tests and must never be set in production.

## Upgrading from 0.x

1.0 renames classes and changes the PIN functions; see
[UPGRADE.md](UPGRADE.md) and [CHANGELOG.md](CHANGELOG.md).

## Versioning

From 1.0.0 the library follows [Semantic Versioning](https://semver.org/).
Releases are git tags; the `main` branch is aliased to `1.x-dev` in Composer.
`Config::VERSION` holds the version of the code you have.

## Development

```sh
composer install
lib/bin/phpunit --testdox
lib/bin/phpstan analyse
```

The tests never touch the network: they use a fake transport, or PHP's built-in
web server on 127.0.0.1 for the curl layer.

CI runs the linter and tests on every supported PHP version (8.4 and 8.5), and
PHPStan at level 8, which checks the code against PHP 8.4. The linter fails on
deprecations as well as syntax errors. The linter and tests also run on nightly
PHP 8.6 and 8.7 builds as an early warning; those jobs may fail without failing
the run.
