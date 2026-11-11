<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * HTTP 403: the account may not do this, for example because it needs Plex Pass.
 */
final class ForbiddenException extends HttpException {}
