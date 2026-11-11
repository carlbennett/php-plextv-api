<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * HTTP 401: the token is missing, invalid, or expired, or a PIN was wrong.
 */
final class UnauthorizedException extends HttpException {}
