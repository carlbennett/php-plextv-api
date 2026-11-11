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
| `Auth::PLEXTV_API_TOKEN_VALIDITY`, `PLEXTV_API_GENERATE_PIN`, `PLEXTV_API_CHECK_PIN`, `User::BASEURL_API_USERS` | removed; URLs are internal |
| `HttpRequest::$redirect_protocols` | `HttpRequest::$protocols` (applies to the first request and redirects) |

`Sharing\User` and `Sharing\UserServer` are `final readonly`: they cannot be extended or modified.

### Behaviour changes

- `Sharing\UserServer::jsonSerialize()` gives `lastSeenAt` as an ISO-8601 string (or null) instead of Unix seconds;
  use `getLastSeenAt()` for a `DateTimeImmutable`.

- `Auth::getForwardUrl()` throws unless `Auth::$forward_url_base` is set to an absolute `https://` URL
  (`http://` only for localhost). It no longer builds the URL from `$_SERVER['HTTP_HOST']`.
- Requests that send `X-Plex-Token` do not follow redirects; a 3xx is reported as an unexpected response code.
- `HttpRequest::execute()` refuses URLs whose protocol is not in `HttpRequest::$protocols` (default `https`), and
  replies larger than `HttpRequest::$max_response_bytes` (default 8 MiB) fail with `error_code`
  `CURLE_FILESIZE_EXCEEDED`.
- `X-Plex-Token` and other credential headers appear as `[redacted]` in `Reply['sent_headers']`.
- A replacement `HttpRequest::$handler` must also return `error_code` in its reply.
- A replacement `HttpRequest::$handler` must also return `retry_after` (seconds, or null).
- Every request that sends a token requires `Config::$client_id`, including `Sharing\User::getUsers()`.

### Exceptions

Every exception still extends `Exceptions\PlexTvAPIException`, so existing `catch` blocks keep working. To handle
specific failures, catch the subclasses:

```
PlexTvAPIException
├── TransportException            connection failed, timed out, or reply too large
├── UnexpectedResponseException   wrong Content-Type, bad JSON or XML, missing or invalid field
└── HttpException                 getStatusCode()
    ├── UnauthorizedException     401
    ├── ForbiddenException        403
    ├── NotFoundException         404
    ├── GoneException             410
    └── RateLimitedException      429, getRetryAfter()
```

Messages changed: they now start with the request, such as `GET /api/users: unexpected HTTP response code: 401`,
and `User::getUsers()` no longer says "access unauthorized"; catch `UnauthorizedException` instead.
