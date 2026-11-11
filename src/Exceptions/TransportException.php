<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Exceptions;

/**
 * The request did not complete: the connection failed, timed out, or the reply was too large.
 */
class TransportException extends PlexTvAPIException {}
