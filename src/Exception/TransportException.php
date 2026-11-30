<?php
declare(strict_types=1);

namespace Galaxy\HttpClient\Exception;

use Galaxy\HttpClient\Transport\ErrorKind;
use RuntimeException;

final class TransportException extends RuntimeException
{

    public function __construct(public readonly ErrorKind $kind, public readonly int $curlCode)
    {
        // Do not expose URLs, headers, credentials, response bodies or cURL's raw error text.
        parent::__construct('HTTP transport failed: ' . $kind->value . '.', $curlCode);
    }

    public static function createFromCurlCode(int $code): self
    {

        if ($code === CURLE_OPERATION_TIMEDOUT) {
            return new self(ErrorKind::Timeout, $code);
        }

        if (in_array($code, [CURLE_COULDNT_RESOLVE_PROXY, CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT], true)) {
            return new self(ErrorKind::Connection, $code);
        }

        foreach ([
                'CURLE_SSL_CONNECT_ERROR', 'CURLE_PEER_FAILED_VERIFICATION', 'CURLE_SSL_CACERT',
                'CURLE_SSL_PEER_CERTIFICATE', 'CURLE_SSL_CERTPROBLEM',
                'CURLE_SSL_CIPHER', 'CURLE_SSL_CACERT_BADFILE', 'CURLE_SSL_ISSUER_ERROR',
                'CURLE_SSL_CRL_BADFILE', 'CURLE_SSL_PINNEDPUBKEYNOTMATCH', 'CURLE_SSL_INVALIDCERTSTATUS',
                'CURLE_SSL_ENGINE_NOTFOUND', 'CURLE_SSL_ENGINE_SETFAILED', 'CURLE_SSL_ENGINE_INITFAILED',
                'CURLE_USE_SSL_FAILED', 'CURLE_ECH_REQUIRED',
            ] as $constant) {
            if (defined($constant) && $code === constant($constant)) {
                return new self(ErrorKind::Tls, $code);
            }
        }

        return new self(ErrorKind::Other, $code);

    }

}
