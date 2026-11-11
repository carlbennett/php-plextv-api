<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * The base of every exception this library throws for a failed request or an unusable reply. Messages name the
 * request (method and path template) and status, never tokens, headers, full URLs, or reply bodies.
 */
class PlexTvAPIException extends \RuntimeException {}
