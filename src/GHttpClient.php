<?php
declare(strict_types=1);

namespace Galaxy\HttpClient;

use Galaxy\HttpClient\Contract\HttpClientInterface;
use Galaxy\HttpClient\Exception\TransportException;
use Galaxy\HttpClient\Response\HttpResponse;
use Galaxy\HttpClient\Transport\Redirect;
use InvalidArgumentException;
use Galaxy\Result\GResult;
use Galaxy\HttpClient\Result\HttpResult;

final class GHttpClient implements HttpClientInterface
{

    public function __construct(private float $connectTimeout = 10.0, private float $timeout = 60.0)
    {
        self::convertTimeoutToMilliseconds($connectTimeout);
        self::convertTimeoutToMilliseconds($timeout);
    }

    public function requestResult(string $method, string $url, array $options = []): GResult
    {
        try {
            return HttpResult::createFromResponse($this->request($method, $url, $options));
        } catch (TransportException $error) {
            return HttpResult::createFromTransportException($error);
        }
    }

    public function request(string $method, string $url, array $options = []): HttpResponse
    {

        $allowed = ['query', 'headers', 'json', 'form', 'body', 'connectTimeout', 'timeout', 'redirects', 'maxRedirects'];
        foreach ($options as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                throw new InvalidArgumentException('Unknown HTTP request option.');
            }
        }

        $method = strtoupper($method);
        if (!preg_match('/\A[A-Z]+\z/D', $method)) {
            throw new InvalidArgumentException('Invalid HTTP method.');
        }

        $parts = parse_url($url);
        if ($parts === false || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new InvalidArgumentException('An absolute HTTP(S) URL is required.');
        }

        $query = array_key_exists('query', $options) ? $options['query'] : [];
        if (!is_array($query)) {
            throw new InvalidArgumentException('Query must be an array.');
        }

        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($encoded !== '') {
            $fragment = strpos($url, '#');
            $suffix = $fragment === false ? '' : substr($url, $fragment);
            $url = $fragment === false ? $url : substr($url, 0, $fragment);
            $url .= (str_contains($url, '?') ? '&' : '?') . $encoded . $suffix;
        }

        $bodyKeys = array_filter(['json', 'form', 'body'], static fn (string $key): bool => array_key_exists($key, $options));
        if (count($bodyKeys) > 1) {
            throw new InvalidArgumentException('Only one of json, form and body may be provided.');
        }

        $headers = self::normalizeRequestHeaders(array_key_exists('headers', $options) ? $options['headers'] : []);
        $body = null;
        if (array_key_exists('json', $options)) {
            $body = json_encode($options['json'], JSON_THROW_ON_ERROR);
            $headers += ['content-type' => ['application/json']];
        } elseif (array_key_exists('form', $options)) {
            if (!is_array($options['form'])) {
                throw new InvalidArgumentException('Form must be an array.');
            }

            $body = http_build_query($options['form'], '', '&', PHP_QUERY_RFC1738);
            $headers += ['content-type' => ['application/x-www-form-urlencoded']];
        } elseif (array_key_exists('body', $options)) {
            if (!is_string($options['body'])) {
                throw new InvalidArgumentException('Raw body must be a string.');
            }

            $body = $options['body'];
        }

        $connect = self::convertTimeoutToMilliseconds(
            array_key_exists(
                'connectTimeout',
                $options
            ) ? $options[
                'connectTimeout'
            ] : $this->connectTimeout
        );
        $timeout = self::convertTimeoutToMilliseconds(array_key_exists('timeout', $options) ? $options['timeout'] : $this->timeout);

        $redirects = array_key_exists('redirects', $options) ? $options['redirects'] : false;
        $maxRedirects = array_key_exists('maxRedirects', $options) ? $options['maxRedirects'] : 5;
        if (!is_bool($redirects) || !is_int($maxRedirects) || $maxRedirects < 0 || $maxRedirects > 20) {
            throw new InvalidArgumentException('Invalid redirect settings.');
        }

        $lines = [];
        foreach ($headers as $name => $values) {

            foreach ($values as $value) {
                $lines[] = $name . ': ' . $value;
            }
        }

        $deadline = hrtime(true) / 1e9 + $timeout / 1000;
        for ($hop = 0; ; $hop++) {

            $remaining = max(1, (int) ceil(($deadline - hrtime(true) / 1e9) * 1000));
            if ($deadline <= hrtime(true) / 1e9) {
                throw TransportException::createFromCurlCode(CURLE_OPERATION_TIMEDOUT);
            }

            $response = $this->sendHttpRequest($method, $url, $lines, $body, $connect, $remaining);
            $location = $response->getHeader('location')[0] ?? null;
            if (!$redirects || $location === null || !in_array($response->status, [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            if ($hop >= $maxRedirects) {
                throw TransportException::createFromCurlCode(CURLE_TOO_MANY_REDIRECTS);
            }

            $url = Redirect::resolveSameOriginUrl($url, $location);
            if (($response->status === 303 && $method !== 'HEAD')
                || (in_array($response->status, [301, 302], true) && $method === 'POST')) {
                $method = 'GET';
                $body = null;
                $lines = array_values(array_filter($lines, static fn (string $line): bool => !preg_match(
                            '/\A(?:content-type|content-length|transfer-encoding):/i', $line
                        )));
            }

        }

    }

    private function sendHttpRequest(string $method, string $url, array $lines, ?string $body, int $connect, int $timeout): HttpResponse
    {

        $responseHeaders = [];
        $handle = curl_init($url);
        if ($handle === false) {
            throw TransportException::createFromCurlCode(CURLE_FAILED_INIT);
        }

        try {

            $settings = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $lines,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT_MS => $connect,
                CURLOPT_TIMEOUT_MS => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_UNRESTRICTED_AUTH => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_FAILONERROR => false,
                CURLOPT_HEADERFUNCTION => static function (\CurlHandle $handle, string $line) use (&$responseHeaders): int {

                    if (preg_match('/\AHTTP\/\S+\s+\d{3}/', $line)) {
                        $responseHeaders = [];
                    } elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $responseHeaders[strtolower(trim($name))][] = trim($value);
                    }

                    return strlen($line);

                },
            ];
            if ($body !== null) {
                $settings[CURLOPT_POSTFIELDS] = $body;
            }

            if ($method === 'HEAD') {
                $settings[CURLOPT_NOBODY] = true;
            }

            if (!curl_setopt_array($handle, $settings)) {
                throw TransportException::createFromCurlCode(CURLE_FAILED_INIT);
            }

            $responseBody = curl_exec($handle);
            if ($responseBody === false) {
                throw TransportException::createFromCurlCode(curl_errno($handle));
            }

            return new HttpResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseHeaders, $responseBody);

        } finally {
            curl_close($handle);
        }

    }

    public function get(string $url, array $options = []): HttpResponse
    {
        return $this->request('GET', $url, $options);
    }

    public function post(string $url, array $options = []): HttpResponse
    {
        return $this->request('POST', $url, $options);
    }

    public function put(string $url, array $options = []): HttpResponse
    {
        return $this->request('PUT', $url, $options);
    }

    public function patch(string $url, array $options = []): HttpResponse
    {
        return $this->request('PATCH', $url, $options);
    }

    public function delete(string $url, array $options = []): HttpResponse
    {
        return $this->request('DELETE', $url, $options);
    }

    private static function convertTimeoutToMilliseconds(mixed $seconds): int
    {
        if ((!is_int($seconds) && !is_float($seconds)) || !is_finite((float) $seconds)
            || $seconds <= 0 || $seconds > 2147483.647) {
            throw new InvalidArgumentException('Timeout must be a finite positive number of seconds.');
        }
        return max(1, (int) ceil($seconds * 1000));
    }

    /** @return array<string, list<string>> */
    private static function normalizeRequestHeaders(mixed $input): array
    {

        if (!is_array($input)) {
            throw new InvalidArgumentException('Headers must be a name/value map.');
        }

        $headers = [];
        foreach ($input as $name => $values) {

            if (!is_string($name) || !preg_match('/\A[!#$%&\x27*+.^_`|~0-9A-Za-z-]+\z/D', $name)) {
                throw new InvalidArgumentException('Invalid HTTP header name.');
            }

            $values = is_array($values) ? $values : [$values];
            if ($values === []) {
                throw new InvalidArgumentException('Header values must not be empty lists.');
            }

            foreach ($values as $value) {
                if (!is_string($value) || preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value)) {
                    throw new InvalidArgumentException('Invalid HTTP header value.');
                }

                $headers[strtolower($name)][] = $value;
            }

        }

        return $headers;

    }

}
