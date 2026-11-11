# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html)
from 1.0.0 onwards. See [UPGRADE.md](UPGRADE.md) for how to move from 0.x.

## [1.0.0] - Unreleased

### Added
- `Config` holds the client identity sent to Plex.tv (`$client_id`, `$product`, `$version`, `$platform`,
  `$device_name`) and the library version (`Config::VERSION`).
- `CHANGELOG.md` and `UPGRADE.md`.
- Composer branch alias `dev-main` => `1.x-dev`.
- `HttpRequest::$max_response_bytes` (default 8 MiB) caps reply bodies, chunked or not.
- `HttpRequest::$ca_bundle` sets a CA bundle for TLS verification.
- `Reply['error_code']` holds the curl error code of a failed transfer, and `Reply['retry_after']` the seconds
  from a `Retry-After` header.
- Typed exceptions, all extending `PlexTvAPIException`: `TransportException`, `UnexpectedResponseException`, and
  `HttpException` (with `getStatusCode()`) with `UnauthorizedException` (401), `ForbiddenException` (403),
  `NotFoundException` (404), `GoneException` (410), and `RateLimitedException` (429, with `getRetryAfter()`).
- `HttpRequest::expectStatus()`, and an optional context argument for it and `HttpRequest::expectReply()`.
- `Account\Account::get($token)` reads the token's account (`GET /api/v2/user`), with its Plex Home status and
  `Account\Subscription` (Plex Pass). The account's token in the reply is never stored.
- `Resources\Resource::getResources($token)` and `getServers($token)` list the account's devices and servers
  (`GET /api/v2/resources`) with their `Resources\Connection`s. `getBestConnection()` and
  `getConnectionsByPreference()` rank connections without any network request, and never pick plain http unless
  `allowInsecure: true` is passed. Connections with unsafe URIs are left out.
- `Home\HomeUser::getHomeUsers($token)` lists the members of a Plex Home (`GET /api/v2/home/users`), and
  `HomeUser::switchUser($token, $uuid, $pin)` switches to a member and returns its token as a `Secret`
  (`POST /api/v2/home/users/{uuid}/switch`). The four-digit PIN is sent in the request body, and a refused switch
  (401 or 403) throws `UnauthorizedException` without retrying.
- Sharing: `Sharing\SharedServer::getSharedServers()`, `invite()`, `update()`, and `remove()` manage who a server
  is shared with (`/api/servers/{machineId}/shared_servers`), with `SharedSection`, `SharingSettings`, and
  `LibrarySection::getSections()` (`GET /api/servers/{machineId}`) for the library ids to share.
- `Sharing\ServerUser::getServerUsers($serverToken)` lists a server's users (`GET /api/v2/server/users`) using the
  server's own Plex.tv token.
- `Sharing\UserServer` getters: `getId()`, `getServerId()`, `getMachineIdentifier()`, `getName()`,
  `getNumLibraries()`, `hasAllLibraries()`, `isOwned()`, `isPending()`, and `getLastSeenAt()`.
- `HttpRequest::encodeForm()`, and JSON request bodies for an `application/json` form MIME type.
- `Devices\Device::getDevices($token)` lists the devices signed in to the account (`GET /api/v2/devices`), and
  `Device::delete($token, $id)` signs one out (`DELETE /api/v2/devices/{id}`).
- `Account\Webhooks::get()`, `set()`, `add()`, and `remove()` manage the account's webhooks
  (`/api/v2/user/webhooks`, Plex Pass). New URLs must be https unless `allowInsecure: true` is passed.
- `Server\ClaimToken::get($token)` gets a token to claim a new server (`GET /api/claim/token.json`), held as a
  `Secret` with `getExpiresAt()` and `isExpired()`.
- `Account\PrivacySettings::get()` and `update()` read and change the account's statistics opt-outs
  (`/api/v2/user/privacy`).
- Public endpoints that need no token or client identifier: `Info\GeoIp::get()` (`/api/v2/geoip`),
  `Info\Feature::getFeatures()` (`/api/v2/features`), and `Info\ReleaseChannel::getReleaseChannels()`
  (`/api/v2/release_channels`).
- `Auth\Pin`, a sign-in PIN with `getExpiresAt()`, `getExpiresIn()`, `isExpired()`, `getQr()`, `isTrusted()`, and
  the user's token as a `Secret` once `isAuthorized()`. `Auth::createPin()` creates one, `Auth::checkPin()` and
  `Pin::check()` poll it, and `Pin::check()` refuses to poll an expired PIN.
- `Auth\Secret` holds tokens returned by the API, such as a server's access token, so that dumps, string casts,
  JSON, and serialization never reveal them; `reveal()` returns the value.
- Every Plex.tv request sends `X-Plex-Product`, `X-Plex-Version`, `X-Plex-Platform`, `X-Plex-Platform-Version`,
  `X-Plex-Device-Name`, and `X-Plex-Client-Identifier` headers.

### Changed
- Classes moved into sub-namespaces: `Auth\Auth`, `Http\HttpRequest`, `Internal\Attributes`, `Sharing\User`,
  and `Sharing\UserServer` (renamed from `Server`).
- `Sharing\User` and `Sharing\UserServer` are final, read-only value objects.
- The default `User-Agent` includes the library version.
- Requests that carry a credential header (`X-Plex-Token`, `Authorization`, `Cookie`) no longer follow redirects,
  which would have sent the token to the redirect target; the 3xx reply is returned instead.
- Requests may only use `https` (`HttpRequest::$protocols`, which may list only `http` and `https`); TLS peer and
  host verification are set explicitly.
- Credential headers in `Reply['sent_headers']` are redacted.
- An extra header replaces a default header of the same name instead of being sent alongside it.
- `HttpRequest::execute()` throws `InvalidArgumentException` when a timeout or limit is zero or negative.
- Form bodies are no longer re-posted after a redirect (`CURLOPT_POSTREDIR` is no longer set).
- `Auth::getForwardUrl()` requires `Auth::$forward_url_base`, which must be an absolute `https` URL (or `http` for
  localhost) without credentials, query, or fragment.
- Exception messages for failed transfers no longer include curl's error text, which can echo the URL.
- Token, PIN and password parameters are marked `#[\SensitiveParameter]`, so they do not appear in stack traces.
- `HttpRequest` is final.
- `Auth` is final.
- A urlencoded form field holding a list is sent as repeated `name[]=value` fields (and an empty list as `name[]=`)
  instead of `name[0]=value`.
- `Sharing\UserServer`'s JSON has `lastSeenAt` as an ISO-8601 string, and `lastSeenAt` and `numLibraries` are
  optional.
- Requests go through one internal helper that builds URLs from a fixed `https://plex.tv` origin, percent-encodes
  path parameters, and sends the token only in the `X-Plex-Token` header.
- Exception messages name the method and path template (e.g. `GET /api/users: unexpected HTTP response code: 401`),
  never the full URL, headers, or body.
- JSON replies are decoded with a depth limit of 64 and big integers kept as strings; XML replies with a DOCTYPE
  are rejected, and libxml may not use the network.
- Reply fields are validated strictly: flags must be true, false, 0, 1, "0", or "1", and whole numbers must not be
  floats, padded, or out of range.
- `Sharing\User::getUsers()` throws `UnauthorizedException` for a rejected token, and requires
  `Config::$client_id` like every other request that sends a token.
- `Auth::generatePINCode()` and `Auth::verifyPINCode()` send the client identifier and product as headers instead of
  query parameters.

### Removed
- `Auth::generatePINCode()`, `Auth::verifyPINCode()`, and the four-argument `Auth::getInteractiveAuthUrl()`; use
  `Auth::createPin()`, `Pin::check()`, and `Auth::getInteractiveAuthUrl($pin, $forwardUrl)`.
- `Auth::PLEXTV_API_INTERACTIVE_AUTH` (now private).
- `IMutable`, `User::allocate()` and `User::commit()` (which only threw).
- `Auth::$client_id` and `Auth::$app_name`; use `Config::$client_id` and `Config::$product`.
- `HttpRequest::$redirect_protocols`; use `HttpRequest::$protocols`, which now covers the first request too.
- `Auth::getForwardUrl()` no longer falls back to the request's `Host` header.
- `Auth::PLEXTV_API_TOKEN_VALIDITY`, `Auth::PLEXTV_API_GENERATE_PIN`, `Auth::PLEXTV_API_CHECK_PIN`, and
  `User::BASEURL_API_USERS`.

## [0.1.0] - 2026-11-03
- Hardened the HTTP transport, sent tokens in headers, validated API attributes, added tests, PHPStan and CI.
  Requires PHP 8.4.

## [0.0.4] - 2024-02-29
- Fixed the path to the vendor directory and tidied the code.

## [0.0.3] - 2022-10-13
- Added the `Auth` class.

## [0.0.2] - 2022-04-10
- Added CI syntax validation.

## [0.0.1] - 2022-04-08
- First pre-release.

[1.0.0]: https://github.com/carlbennett/php-plextv-api/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/carlbennett/php-plextv-api/compare/v0.0.4...v0.1.0
[0.0.4]: https://github.com/carlbennett/php-plextv-api/compare/v0.0.3...v0.0.4
[0.0.3]: https://github.com/carlbennett/php-plextv-api/compare/v0.0.2...v0.0.3
[0.0.2]: https://github.com/carlbennett/php-plextv-api/compare/v0.0.1...v0.0.2
[0.0.1]: https://github.com/carlbennett/php-plextv-api/releases/tag/v0.0.1
