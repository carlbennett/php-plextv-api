<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * Plex.tv replied with an HTTP status code that the request did not expect.
 */
class HttpException extends PlexTvAPIException
{
    private readonly int $statusCode;

    /**
     * @param int $statusCode The HTTP status code of the reply.
     * @param string $message A message without secrets; defaults to one naming the status code.
     */
    public function __construct(int $statusCode, string $message = '', ?\Throwable $previous = null)
    {
        $this->statusCode = $statusCode;
        parent::__construct($message !== '' ? $message : \sprintf('unexpected HTTP response code: %d', $statusCode), $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Creates the exception class that matches a status code, such as NotFoundException for 404.
     *
     * @param int $statusCode The HTTP status code of the reply.
     * @param ?int $retryAfter Seconds from the Retry-After header, used for 429.
     * @param string $message A message without secrets; defaults to one naming the status code.
     */
    public static function fromStatus(int $statusCode, ?int $retryAfter = null, string $message = ''): self
    {
        return match ($statusCode)
        {
            401 => new UnauthorizedException($statusCode, $message),
            403 => new ForbiddenException($statusCode, $message),
            404 => new NotFoundException($statusCode, $message),
            410 => new GoneException($statusCode, $message),
            429 => new RateLimitedException($statusCode, $message, null, $retryAfter),
            default => new self($statusCode, $message),
        };
    }
}
