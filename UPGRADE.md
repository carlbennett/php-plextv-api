# Upgrading

## Upgrading from 0.x to 1.0

1.0 is a major release. Old class names are not aliased, so update every reference below. Catching
`Exceptions\PlexTvAPIException` still catches every error the library throws.

### Renamed classes

All classes live under `CarlBennett\PlexTvAPI\`.

| 0.x            | 1.0                                     |
|----------------|-----------------------------------------|
| `Auth`         | `Auth\Auth`                             |
| `HttpRequest`  | `Http\HttpRequest`                      |
| `User`         | `Sharing\User`                          |
| `Server`       | `Sharing\UserServer`                    |
| `Attributes`   | `Internal\Attributes` (internal)        |
| `IMutable`     | removed                                 |

### Moved and removed members

| 0.x                         | 1.0                                                  |
|-----------------------------|------------------------------------------------------|
| `Auth::$client_id`          | `Config::$client_id`                                 |
| `Auth::$app_name`           | `Config::$product`                                   |
| `User::allocate()`          | removed; users are built by their constructor        |
| `User::commit()`            | removed; it always threw                             |

`Sharing\User` and `Sharing\UserServer` are `final readonly`: they cannot be extended or modified.
