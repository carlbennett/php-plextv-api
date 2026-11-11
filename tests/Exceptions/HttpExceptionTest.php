<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Exceptions;

use \CarlBennett\PlexTvAPI\Exceptions\HttpException;
use \CarlBennett\PlexTvAPI\Exceptions\PlexTvAPIException;
use \CarlBennett\PlexTvAPI\Exceptions\RateLimitedException;
use \CarlBennett\PlexTvAPI\Exceptions\TransportException;
use \CarlBennett\PlexTvAPI\Exceptions\UnauthorizedException;
use \CarlBennett\PlexTvAPI\Exceptions\UnexpectedResponseException;
use \CarlBennett\PlexTvAPI\Http\HttpRequest;
use \PHPUnit\Framework\TestCase;

class HttpExceptionTest extends TestCase
{
    public function testHierarchy(): void
    {
        $this->assertInstanceOf(\RuntimeException::class, new PlexTvAPIException());
        $this->assertInstanceOf(PlexTvAPIException::class, new TransportException());
        $this->assertInstanceOf(PlexTvAPIException::class, new UnexpectedResponseException());
        $this->assertInstanceOf(PlexTvAPIException::class, new HttpException(500));
        $this->assertInstanceOf(UnauthorizedException::class, HttpException::fromStatus(401));
        $this->assertSame(HttpException::class, HttpException::fromStatus(418)::class);
    }

    public function testDefaultMessageAndCode(): void
    {
        $e = new UnauthorizedException(401);
        $this->assertSame('unexpected HTTP response code: 401', $e->getMessage());
        $this->assertSame(401, $e->getCode());
        $this->assertSame(401, $e->getStatusCode());
    }

    public function testRetryAfterIsCappedAndNotNegative(): void
    {
        $this->assertSame(RateLimitedException::MAX_RETRY_AFTER, (new RateLimitedException(429, '', null, \PHP_INT_MAX))->getRetryAfter());
        $this->assertSame(0, (new RateLimitedException(429, '', null, -5))->getRetryAfter());
        $this->assertNull((new RateLimitedException())->getRetryAfter());
        $e = HttpException::fromStatus(429, 30);
        $this->assertInstanceOf(RateLimitedException::class, $e);
        $this->assertSame(30, $e->getRetryAfter());
    }

    public function testParseRetryAfter(): void
    {
        $this->assertSame(120, HttpRequest::parseRetryAfter(' 120 '));
        $this->assertSame(999999999, HttpRequest::parseRetryAfter('99999999999999999999'));
        $this->assertSame(0, HttpRequest::parseRetryAfter('Wed, 21 Oct 2015 07:28:00 GMT'));
        $future = \gmdate('D, d M Y H:i:s \G\M\T', \time() + 60);
        $this->assertEqualsWithDelta(60, HttpRequest::parseRetryAfter($future), 2);
        $this->assertNull(HttpRequest::parseRetryAfter('soon'));
        $this->assertNull(HttpRequest::parseRetryAfter('-1'));
    }
}
