<?php
declare(strict_types=1);

$context = stream_context_create(['ssl' => ['local_cert' => $argv[2], 'verify_peer' => false]]);
$server = stream_socket_server(
    'tcp://127.0.0.1:' . $argv[
        1
    ],
    $errno,
    $error,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    $context
);
if ($server === false) {
    exit(2);
}

for ($i = 0; $i < 5; $i++) {

    $client = @stream_socket_accept($server, 5);
    if ($client === false) {
        break;
    }
    stream_set_timeout($client, 2);
    if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fwrite($client, "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nOK");
    }
    fclose($client);

}
fclose($server);
