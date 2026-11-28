<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Contract;

use Galaxy\HttpClient\Response\HttpResponse;
use Galaxy\Result\GResult;

interface HttpClientInterface
{
    public function requestResult(string $method, string $url, array $options = []): GResult;

    public function request(string $method, string $url, array $options = []): HttpResponse;
}
