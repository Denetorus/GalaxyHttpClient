<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Response;

final readonly class HttpResponse
{

    /** @param array<string, list<string>> $headers Lowercase names; repeated values remain separate. */
    public function __construct(public int $status, public array $headers, public string $body)
    {
    }

    /** @return list<string> */
    public function getHeader(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

}
