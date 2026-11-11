<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * Plex.tv replied, but not with what was expected: wrong Content-Type, an empty or undecodable body, or a missing or
 * invalid field. The message names the field, never its value.
 */
class UnexpectedResponseException extends PlexTvAPIException {}
