<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Transport;

enum ErrorKind: string
{
    case Timeout = 'timeout';
    case Connection = 'connection';
    case Tls = 'tls';
    case Other = 'other';
}
