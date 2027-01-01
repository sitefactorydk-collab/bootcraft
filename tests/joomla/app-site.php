<?php

/**
 * Takes the place of the websites on which AI apps describe themselves, so that the tests need no internet.
 *
 * It is a proxy that answers every address itself. install-cycle.sh starts it, and ai.php enters it as the proxy of the
 * test site. Every address that was asked for is written to the log.
 *
 * Usage: php tests/joomla/app-site.php <port> <file with certificate and key> <log>
 *
 * @package    Bootcraft
 * @copyright  (C) 2026 Sitefactory
 * @license    GPL-2.0-or-later
 */

declare(strict_types=1);

[, $port, $certificate, $log] = $argv;

$server = stream_socket_server("tcp://127.0.0.1:$port", $code, $message, context: stream_context_create([
    'ssl' => ['local_cert' => $certificate],
])) ?: throw new RuntimeException($message);

/** Reads up to the empty line after the headers. */
$read = static function (mixed $connection): string {
    $request = '';

    while (!str_ends_with($request, "\r\n\r\n") && ($line = fgets($connection)) !== false) {
        $request .= $line;
    }

    return $request;
};

while (true) {
    $connection = @stream_socket_accept($server, -1);

    if ($connection === false) {
        continue;
    }

    stream_set_timeout($connection, 5);

    if (!preg_match('~^CONNECT ([a-z0-9.-]+):443 ~', $read($connection), $match)) {
        fclose($connection);
        continue;
    }

    fwrite($connection, "HTTP/1.1 200 OK\r\n\r\n");

    if (!@stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fclose($connection);
        continue;
    }

    preg_match('~^GET (\S+) ~', $read($connection), $path);
    $url = "https://$match[1]" . ($path[1] ?? '');
    file_put_contents($log, "$url\n", FILE_APPEND);

    $type     = 'application/json';
    $status   = '200 OK';
    $document = (string) json_encode([
        'client_id'                  => $url,
        'client_name'                => 'Known <b>app</b>',
        'redirect_uris'              => ['http://localhost/callback'],
        'token_endpoint_auth_method' => 'none',
    ], JSON_UNESCAPED_SLASHES);

    switch ($path[1] ?? '') {
        case '/moved.json':
            $status = "302 Found\r\nLocation: https://$match[1]/app.json";
            break;
        case '/missing.json':
            $status = '404 Not Found';
            break;
        case '/page.json':
            $type = 'text/html';
            break;
        case '/other.json':
            $document = str_replace('other.json', 'app.json', $document);
            break;
        case '/large.json':
            // Without its size, so that the website has to notice it itself.
            $document .= str_repeat(' ', 2_000_000);
            break;
    }

    @fwrite($connection, "HTTP/1.1 $status\r\nContent-Type: $type\r\nConnection: close\r\n\r\n$document");
    fclose($connection);
}
