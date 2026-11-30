<?php
declare(strict_types=1);

use Galaxy\HttpClient\Contract\HttpClientInterface;
use Galaxy\HttpClient\Exception\TransportException;
use Galaxy\HttpClient\GHttpClient;
use Galaxy\HttpClient\Response\HttpResponse;
use Galaxy\HttpClient\Result\HttpResult;
use Galaxy\HttpClient\Transport\ErrorKind;
use Galaxy\HttpClient\Transport\Redirect;

$root = realpath($argv[1] ?? '');
if ($root === false || !is_file($root . '/vendor/autoload.php')) {
    throw new InvalidArgumentException('Installed consumer directory required.');
}
require $root . '/vendor/autoload.php';
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    ++$checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$lock = json_decode(file_get_contents($root . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$names = array_column($lock['packages'], 'name');
sort($names);
$assert($names === ['denetorus/galaxy-http-client', 'denetorus/galaxy-result'], 'Unexpected runtime dependencies.');
$assert(($lock['packages-dev'] ?? []) === [], 'Development dependencies installed.');
$installed = json_decode(file_get_contents($root . '/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
$package = array_values(array_filter($installed['packages'],
    static fn (array $p): bool => $p['name'] === 'denetorus/galaxy-http-client'))[0];
$assert(in_array('MIT', $package['license'], true), 'MIT metadata missing.');
$assert($package['require']['denetorus/galaxy-result'] === '^0.3.0', 'Result constraint differs.');
$assert(isset($package['require']['ext-curl']), 'cURL extension requirement missing.');
$base = realpath($root . '/vendor/denetorus/galaxy-http-client');
$assert(!is_link($base), 'Package must be a physical install.');
foreach ([GHttpClient::class, HttpClientInterface::class, HttpResponse::class, HttpResult::class,
    TransportException::class, ErrorKind::class, Redirect::class] as $class) {
    $path = (new ReflectionClass($class))->getFileName();
    $assert(str_starts_with(realpath($path), $base . DIRECTORY_SEPARATOR), 'Class loaded outside installed package.');
}
$assert(!class_exists('Galaxy\\Application\\GApp'), 'Unexpected Application dependency.');
$assert(!class_exists('Galaxy\\Validation\\GCheck'), 'Unexpected Validation dependency.');
$client = new GHttpClient();
$assert($client instanceof HttpClientInterface, 'Client interface missing.');
$response = new HttpResponse(200, ['x-test' => ['a', 'b']], 'body');
$assert($response->getHeader('X-TEST') === ['a', 'b'], 'Header lookup differs.');
$assert(HttpResult::createFromResponse($response)->getBusinessCode() === 0, 'Success classification differs.');
$assert(HttpResult::createFromResponse(new HttpResponse(503, [], 'unavailable'))->getBusinessCode() === 112,
    'Response failure classification differs.');
$assert(HttpResult::createFromTransportException(TransportException::createFromCurlCode(CURLE_COULDNT_CONNECT))->getBusinessCode() === 100,
    'Transport classification differs.');
echo 'PASS consumer: ', $checks, ' checks; runtime-only dependencies, MIT, PSR-4 and installed classes.', PHP_EOL;
