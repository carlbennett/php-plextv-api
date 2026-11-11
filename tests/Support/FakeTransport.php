<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

namespace CarlBennett\PlexTvAPI\Tests\Support;

use \CarlBennett\PlexTvAPI\Http\HttpRequest;

/**
 * Stands in for the curl transport: records each request and answers with queued replies.
 *
 * @phpstan-import-type Reply from HttpRequest
 * @phpstan-type Request array{method: string, url: string, form_mime_type: string, form: ?array<string, mixed>, headers: list<string>, redact_query: bool}
 */
class FakeTransport
{
    /** @var list<Request> */
    public array $requests = [];

    /** @var list<array{error: string, error_code: int, reply: string|false, reply_http_code: int, reply_mime_type: ?string, retry_after: ?int}> */
    private array $replies = [];

    public static function install(): self
    {
        $transport = new self();
        HttpRequest::$handler = \Closure::fromCallable([$transport, 'handle']);
        return $transport;
    }

    public static function uninstall(): void
    {
        HttpRequest::$handler = null;
    }

    /**
     * @param string|false $body The reply body, or false for a transport failure.
     * @param int $error_code The curl error code of a transport failure; defaults to "couldn't connect".
     * @param ?int $retry_after Seconds from a Retry-After header.
     */
    public function queue(int $code, ?string $mime_type = null, string|false $body = '', string $error = '', int $error_code = 0, ?int $retry_after = null): self
    {
        $this->replies[] = [
            'error' => $error,
            'error_code' => $body === false && $error_code === 0 ? \CURLE_COULDNT_CONNECT : $error_code,
            'reply' => $body,
            'reply_http_code' => $code,
            'reply_mime_type' => $mime_type,
            'retry_after' => $retry_after,
        ];
        return $this;
    }

    /**
     * @param ?array<string, mixed> $form
     * @param list<string> $extra_headers
     * @return Reply
     */
    public function handle(string $method, string $url, string $form_mime_type, ?array $form, array $extra_headers, bool $redact_query = false): array
    {
        self::assertTokenOnlyInHeader($url, $form, $extra_headers);

        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'form_mime_type' => $form_mime_type,
            'form' => $form,
            'headers' => $extra_headers,
            'redact_query' => $redact_query,
        ];

        $reply = \array_shift($this->replies);
        if ($reply === null)
            throw new \LogicException(\sprintf('no reply queued for %s %s', $method, \strtok($url, '?')));

        return ['sent_headers' => $extra_headers, 'url' => $url] + $reply;
    }

    /**
     * Fails the test run if a token sent in the X-Plex-Token header also appears in the URL or the form.
     *
     * @param ?array<string, mixed> $form
     * @param list<string> $headers
     */
    private static function assertTokenOnlyInHeader(string $url, ?array $form, array $headers): void
    {
        foreach ($headers as $header)
        {
            if (\stripos($header, 'X-Plex-Token:') !== 0) continue;

            $token = \trim(\substr($header, \strlen('X-Plex-Token:')));
            $form_text = \var_export($form, true);
            if ($token !== '' && (\str_contains($url, $token) || \str_contains(\rawurldecode($url), $token) || \str_contains($form_text, $token)))
                throw new \LogicException('a token was sent outside the X-Plex-Token header');
        }
    }

    /**
     * @return Request
     */
    public function lastRequest(): array
    {
        $request = \end($this->requests);
        if ($request === false)
            throw new \LogicException('no request was made');

        return $request;
    }
}
