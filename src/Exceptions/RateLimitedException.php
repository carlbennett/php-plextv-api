<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * HTTP 429: too many requests. The library does not retry; wait getRetryAfter() seconds, when known, and try again.
 */
final class RateLimitedException extends HttpException
{
    /** The longest wait reported by getRetryAfter(), in seconds. */
    public const int MAX_RETRY_AFTER = 86400;

    private readonly ?int $retryAfter;

    /**
     * @param ?int $retryAfter Seconds from the Retry-After header; capped at MAX_RETRY_AFTER.
     */
    public function __construct(int $statusCode = 429, string $message = '', ?\Throwable $previous = null, ?int $retryAfter = null)
    {
        parent::__construct($statusCode, $message, $previous);
        $this->retryAfter = $retryAfter === null ? null : \max(0, \min(self::MAX_RETRY_AFTER, $retryAfter));
    }

    /**
     * @return ?int Seconds to wait before retrying, or null if Plex.tv did not say.
     */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
