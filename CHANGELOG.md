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

### Changed
- Classes moved into sub-namespaces: `Auth\Auth`, `Http\HttpRequest`, `Internal\Attributes`, `Sharing\User`,
  and `Sharing\UserServer` (renamed from `Server`).
- `Sharing\User` and `Sharing\UserServer` are final, read-only value objects.
- The default `User-Agent` includes the library version.

### Removed
- `IMutable`, `User::allocate()` and `User::commit()` (which only threw).
- `Auth::$client_id` and `Auth::$app_name`; use `Config::$client_id` and `Config::$product`.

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
