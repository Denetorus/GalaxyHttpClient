<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Result;

use Galaxy\HttpClient\Exception\TransportException;
use Galaxy\HttpClient\Response\HttpResponse;
use Galaxy\HttpClient\Transport\ErrorKind;
use Galaxy\Result\GResult;

final class HttpResult
{

    public static function createFromResponse(HttpResponse $response): GResult
    {

        $result = (new GResult())->replaceData([
            'status' => $response->status, 'headers' => $response->headers, 'body' => $response->body,
        ]);
        if ($response->status >= 200 && $response->status < 300) {
            return $result;
        }

        [$code, $text, $category] = match (true) {
            in_array($response->status, [408, 504], true) => [101, 'External HTTP request timed out.', 'timeout'],
            in_array($response->status, [401, 403], true)
                => [110, 'External service denied access.', 'upstream_response'],
            $response->status === 429 => [111, 'External service rate limit reached.', 'unavailable'],
            $response->status === 503 => [112, 'External service is unavailable.', 'unavailable'],
            $response->status >= 500 && $response->status < 600 => [113, 'External service returned a server error.', 'upstream_response'],
            default => [114, 'External service returned a non-success response.', 'upstream_response'],
        };
        $result->addError($code, $text, ['category' => $category, 'httpStatus' => $response->status]);
        return $result;

    }

    public static function createFromTransportException(TransportException $error): GResult
    {

        [$code, $text, $category] = match (true) {
            $error->kind === ErrorKind::Timeout => [101, 'HTTP transport timed out.', 'timeout'],
            $error->kind === ErrorKind::Connection => [100, 'HTTP connection failed.', 'unavailable'],
            $error->kind === ErrorKind::Tls => [102, 'HTTP TLS verification or negotiation failed.', 'upstream_response'],
            in_array($error->curlCode, [0, CURLE_TOO_MANY_REDIRECTS], true)
                => [104, 'HTTP redirect policy or limit violated.', 'upstream_response'],
            default => [103, 'HTTP transport failed.', 'upstream_response'],
        };

        $result = new GResult();
        $result->addError($code, $text, ['category' => $category, 'curlCode' => $error->curlCode]);
        return $result;

    }

}