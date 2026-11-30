<?php
declare(strict_types=1);

require __DIR__ . '/autoload.php';
require __DIR__ . '/Support/LoopbackServer.php';

use Galaxy\HttpClient\GHttpClient;
use Galaxy\HttpClient\Exception\TransportException;
use Galaxy\HttpClient\Tests\Support\LoopbackServer;
use Galaxy\HttpClient\Transport\ErrorKind;
use Galaxy\HttpClient\Transport\Redirect;

$checks = 0;

function same(mixed $expected, mixed $actual): void
{
    global $checks;
    $checks++;
    if ($expected !== $actual) {
        throw new RuntimeException('Check failed: ' . $checks);
    }
}

function fails(Closure $action, string $type): Throwable
{

    try {
        $action();
    } catch (Throwable $error) {
        same(true, $error instanceof $type);
        return $error;
    }
    throw new RuntimeException('Expected failure.');

}

$server = new LoopbackServer(__DIR__ . '/fixtures/router.php');
try {

    $client = new GHttpClient();
    $base = $server->url;
    $result = $client->requestResult('GET', $base . '/echo');
    same(true, $result->isSuccess());
    same(200, $result->getAllData()['status']);
    same(113, $client->requestResult('GET', $base . '/error')->getBusinessCode());
    same(114, $client->requestResult('GET', $base . '/redirect')->getBusinessCode());
    same(101, $client->requestResult('GET', $base . '/slow', ['timeout' => 0.03])->getBusinessCode());

    foreach ([401 => 110, 403 => 110, 408 => 101, 429 => 111, 503 => 112, 504 => 101, 500 => 113,
        502 => 113, 599 => 113, 600 => 114, 499 => 114, 404 => 114, 302 => 114] as $status => $code) {

        $result = \Galaxy\HttpClient\Result\HttpResult::createFromResponse(
            new \Galaxy\HttpClient\Response\HttpResponse($status, ['x-test' => ['value']], 'body'),
        );
        same($code, $result->getBusinessCode());
        same($status, $result->getAllData()['status']);
        same('body', $result->getAllData()['body']);
        same($status, array_values($result->getErrors())[0]['context']['httpStatus']);
        same(1, $result->getConsoleCode());

    }

    foreach ([CURLE_COULDNT_CONNECT => 100, CURLE_OPERATION_TIMEDOUT => 101,
        CURLE_SSL_CONNECT_ERROR => 102, CURLE_RECV_ERROR => 103, CURLE_TOO_MANY_REDIRECTS => 104, 0 => 104] as $curl => $code) {
        $result = \Galaxy\HttpClient\Result\HttpResult::createFromTransportException(TransportException::createFromCurlCode($curl));
        same($code, $result->getBusinessCode());
        same($curl, array_values($result->getErrors())[0]['context']['curlCode']);
        same([], $result->getAllData());
    }

    $binary = \Galaxy\HttpClient\Result\HttpResult::createFromResponse(
        new \Galaxy\HttpClient\Response\HttpResponse(200, [], "\xff\x00"),
    );
    same("\xff\x00", $binary->getAllData()['body']);
    same(true, \Galaxy\HttpClient\Result\HttpResult::createFromResponse(
        new \Galaxy\HttpClient\Response\HttpResponse(204, [], ''),
    )->isSuccess());
    fails(fn () => $client->requestResult('GET', $base, ['unknown' => true]), InvalidArgumentException::class);

    $response = $client->get($base . '/echo?old=1#fragment', ['query' => ['q' => 'a b', 'n' => [1, 2]],
            'headers' => ['X-Probe' => 'value']]);
    $data = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
    same(200, $response->status);
    same(['old' => '1', 'q' => 'a b', 'n' => ['1', '2']], $data['query']);
    same('value', array_change_key_case($data['headers'])['x-probe']);
    same(['one', 'two'], $response->getHeader('X-REPEAT'));
    same([], $response->getHeader('missing'));

    foreach (['post' => 'POST', 'put' => 'PUT', 'patch' => 'PATCH', 'delete' => 'DELETE'] as $call => $method) {
        $r = $client->$call($base . '/echo', ['body' => 'a' . "\0" . 'b', 'headers' => ['Content-Type' => 'text/plain']]);
        $data = json_decode($r->body, true, flags: JSON_THROW_ON_ERROR);
        same($method, $data['method']);
        same('a' . "\0" . 'b', $data['body']);
    }

    $data = json_decode($client->post($base, ['form' => ['a' => 'x y', 'n' => [1, 2]]])->body, true);
    same(['a' => 'x y', 'n' => ['1', '2']], $data['form']);
    same('a=x+y&n%5B0%5D=1&n%5B1%5D=2', $data['body']);

    $data = json_decode($client->post($base, ['json' => ['key' => 1]])->body, true);
    same('{"key":1}', $data['body']);
    same('application/json', array_change_key_case($data['headers'])['content-type']);
    same('null', json_decode($client->post($base, ['json' => null])->body, true)['body']);
    same('', json_decode($client->post($base, ['body' => ''])->body, true)['body']);
    same('', json_decode($client->post($base)->body, true)['body']);

    same(500, $client->get($base . '/error')->status);
    same(302, $client->get($base . '/redirect')->status);
    same(200, $client->get($base . '/redirect', ['redirects' => true])->status);
    same(200, $client->post($base . '/redirect', ['redirects' => true, 'body' => 'payload'])->status);
    same('GET', json_decode($client->post($base . '/redirect', ['redirects' => true])->body, true)['method']);

    foreach (['/foreign', '/protocol', '/loop'] as $path) {
        $error = fails(fn () => $client->get($base . $path, ['redirects' => true, 'maxRedirects' => 1,
                    'headers' => ['Authorization' => 'synthetic']]), TransportException::class);
        same(ErrorKind::Other, $error->kind);
    }

    $error = fails(fn () => $client->get($base . '/slow', ['timeout' => 0.03]), TransportException::class);
    same(ErrorKind::Timeout, $error->kind);

    // A reserved-and-closed port provides a real refused connection without public networking.
    $closed = stream_socket_server('tcp://127.0.0.1:0', $errno, $message);
    $address = stream_socket_get_name($closed, false);
    fclose($closed);
    $error = fails(fn () => $client->get('http://' . $address, ['timeout' => 0.5]), TransportException::class);
    same(ErrorKind::Connection, $error->kind);
    same(false, str_contains($error->getMessage(), $address));

    foreach ([['json' => null, 'form' => []], ['body' => '', 'form' => []], ['json' => [], 'body' => null],
            ['verify' => false], ['curl' => []], ['timeout' => 0], ['connectTimeout' => INF], ['body' => []],
            ['headers' => ['Bad' => "a\r\nb"]], ['headers' => ["Bad\r\n" => 'x']], ['query' => 'bad'],
            ['form' => null], ['redirects' => 1], ['maxRedirects' => -1], ['timeout' => null], ['headers' => null],
            ['query' => null], ['redirects' => null], ['timeout' => PHP_INT_MAX]] as $options) {
        fails(fn () => $client->get($base, $options), InvalidArgumentException::class);
    }

    foreach ([
            'file:///tmp/data',
            'ftp://example.invalid/',
            'relative',
            "http://user:pass@127.0.0.1/",
            "http://bad\r\n"
        ] as $url) {
        fails(fn () => $client->get($url), InvalidArgumentException::class);
    }
    fails(fn () => $client->request("GET\r\n", $base), InvalidArgumentException::class);
    fails(fn () => $client->post($base, ['json' => "\xff"]), JsonException::class);

    foreach ([CURLE_OPERATION_TIMEDOUT => ErrorKind::Timeout, CURLE_COULDNT_RESOLVE_HOST => ErrorKind::Connection,
            CURLE_SSL_CONNECT_ERROR => ErrorKind::Tls, CURLE_SSL_CACERT => ErrorKind::Tls,
            CURLE_RECV_ERROR => ErrorKind::Other] as $code => $kind) {
        same($kind, TransportException::createFromCurlCode($code)->kind);
    }
    same($base . '/b?q=1', Redirect::resolveSameOriginUrl($base . '/a/c', '../b?q=1'));
    same($base . '/a/', Redirect::resolveSameOriginUrl($base . '/a/b/c', '..'));

} finally {
    $server->stop();
}

// Actual self-signed TLS endpoint must be rejected by the production client.
$config = ['config' => __DIR__ . '/fixtures/openssl.cnf', 'private_key_bits' => 2048, 'digest_alg' => 'sha256'];
$key = openssl_pkey_new($config);
$csr = openssl_csr_new(['commonName' => 'localhost'], $key, $config);
$certificate = openssl_csr_sign($csr, null, $key, 1, $config);
openssl_x509_export($certificate, $public);
openssl_pkey_export($key, $private, null, $config);
$pem = tempnam(sys_get_temp_dir(), 'galaxy-http-tls-');
file_put_contents($pem, $public . $private);
$tls = null;
try {
    $tls = new LoopbackServer(__DIR__ . '/fixtures/tls.php', [$pem]);
    $error = fails(fn () => (new GHttpClient())->get(str_replace('http:', 'https:', $tls->url), ['timeout' => 2]),
        TransportException::class);
    same(ErrorKind::Tls, $error->kind);
    same(102, (new GHttpClient())->requestResult('GET', str_replace('http:', 'https:', $tls->url), ['timeout' => 2])->getBusinessCode());
} finally {
    $tls?->stop();
    unlink($pem);
}
echo 'PASS GalaxyHttpClient: ', $checks, ' checks, real loopback HTTP/TLS, no public API calls.', PHP_EOL;
