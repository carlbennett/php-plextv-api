<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * HTTP 410: Plex.tv has retired this endpoint.
 */
final class GoneException extends HttpException {}
