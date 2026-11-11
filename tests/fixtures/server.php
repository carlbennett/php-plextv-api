<?php /* vim: set colorcolumn= expandtab shiftwidth=4 softtabstop=4 tabstop=4 smarttab: */

// Router for PHP's built-in web server, used by tests/Http/HttpRequestTest.php.

$path = \parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH);

$log = \getenv('PLEXTV_TEST_LOG');
if (\is_string($log) && $log !== '')
    \file_put_contents($log, \json_encode(['uri' => $_SERVER['REQUEST_URI'], 'headers' => \getallheaders()]) . "\n", \FILE_APPEND | \LOCK_EX);

switch ($path)
{
    case '/redirect':
        \header('Location: /echo?redirected=1', true, 302);
        return true;

    case '/redirect-to':
        // ?port=N redirects to the echo route of another local server
        \header(\sprintf('Location: http://127.0.0.1:%d/echo?redirected=1', (int) ($_GET['port'] ?? 0)), true, 302);
        return true;

    case '/big':
        // streams ?bytes=N bytes without a Content-Length, so the reply is chunked
        \header('Content-Type: application/octet-stream');
        $left = (int) ($_GET['bytes'] ?? 0);
        $chunk = \str_repeat('x', 65536);
        while ($left > 0)
        {
            echo \substr($chunk, 0, \min($left, 65536));
            \flush();
            $left -= 65536;
        }
        return true;

    case '/big-length':
        // sends ?bytes=N bytes with a Content-Length
        $bytes = (int) ($_GET['bytes'] ?? 0);
        \header('Content-Type: application/octet-stream');
        \header('Content-Length: ' . $bytes);
        echo \str_repeat('x', $bytes);
        return true;

    case '/rate-limited':
        // replies 429, with ?after=V as the Retry-After header when given
        \http_response_code(429);
        \header('Content-Type: application/json');
        if (isset($_GET['after'])) \header('Retry-After: ' . $_GET['after']);
        echo '{"error":"slow down"}';
        return true;

    case '/redirect-rate-limited':
        // a redirect whose own Retry-After must not carry over to the reply it leads to
        \header('Retry-After: 99');
        \header('Location: /echo?redirected=1', true, 302);
        return true;

    case '/slow':
        \sleep(5);
        echo 'too late';
        return true;

    case '/no-content-type':
        \header('Content-Type:');
        echo 'no type';
        return true;

    case '/echo':
    default:
        \header('Content-Type: application/json; charset=utf-8');
        echo \json_encode([
            'method' => $_SERVER['REQUEST_METHOD'],
            'query' => $_GET,
            'headers' => \getallheaders(),
            'body' => \file_get_contents('php://input'),
            'post' => $_POST,
        ]);
        return true;
}
