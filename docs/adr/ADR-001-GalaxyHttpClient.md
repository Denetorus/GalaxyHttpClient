# ADR-001 — GalaxyHttpClient

Status: Accepted
Date: 2026-11-28

[Русский](ADR-001-GalaxyHttpClient.ru.md)

## Responsibility

GalaxyHttpClient is an independent synchronous buffered HTTP transport. PHP >=8.4, ext-curl,
denetorus/galaxy-result ^0.3.0 are required. Composer name: denetorus/galaxy-http-client; PSR-4 namespace
Galaxy\HttpClient; license MIT. There is no dependency on Application, a container, Validation or any business API.
Test-only requirements are proc_open, local sockets and ext-openssl. No development packages are required.

## Contracts

GHttpClient implements Contract\HttpClientInterface::request(): HttpResponse and requestResult(): GResult.
get/post/put/patch/delete convenience methods use the raw contract. Raw HTTP statuses do not throw;
transport errors throw TransportException. HttpResponse is readonly: status, normalized header-name map to lists,
body bytes; getHeader is case insensitive. Only the final response header block is kept.

Result mode uses `HttpResult::createFromResponse()` / `HttpResult::createFromTransportException()`. A response stores status/headers/body in data,
including on HTTP error. Transport failure has empty data. Only 2xx is successful. Configuration/encoding errors
still throw. JSON bodies are neither decoded nor interpreted as business errors. Result codes are documented below;
consoleCode is 1, context contains category and curlCode/httpStatus without sensitive transport details.

| Code | Meaning |
|---:|---|
| 100 | Connection/DNS |
| 101 | Transport timeout or HTTP 408/504 |
| 102 | TLS |
| 103 | Other transport |
| 104 | Redirect policy/limit |
| 110 | HTTP 401/403 |
| 111 | HTTP 429 |
| 112 | HTTP 503 |
| 113 | Other HTTP 5xx |
| 114 | Other non-2xx |

The component owns range 100–150; unused codes are not emitted. Categories are timeout/unavailable/upstream_response.
Outgoing HTTP statuses and disclosure of response headers/body belong to the caller.

## Request policy

Options: query, headers, json, form, body, connectTimeout, timeout, redirects, maxRedirects. Unknown keys are rejected.
json/form/body are exclusive by presence. Query uses RFC3986, form RFC1738; explicit content-type wins over defaults.
Methods are uppercased nonempty ASCII letters. URLs must be absolute HTTP(S), with a host, no credentials or
ASCII controls/spaces. Header names use HTTP token syntax; values reject controls except HTAB.

Connect/total timeout defaults are 10/60 seconds. Overrides are finite positive int/float seconds <=2147483.647,
converted to milliseconds. TLS peer and hostname verification cannot be disabled. CA/proxy settings come from cURL.
TransportException messages do not disclose raw cURL diagnostics, request URL, credentials, headers or body.

Redirects are off by default. Enabled redirects retain scheme/host/effective port, reject malformed locations,
and share the total timeout. Max redirects is integer 0..20, default 5. 301/302 POST and 303 non-HEAD become GET
without body-related headers; 307/308 retain method/body. Redirect is an internal policy helper.

## Boundaries and verification

No retries, cache, cookie jar, streaming, async, response size limit or application lifecycle integration.
The host owns destination policy, authorization and business interpretation. Response data is not sanitized for public use.

Source and independently installed-package suites use real loopback HTTP/TLS and synthetic inputs. Installed mode
does not override autoloading with source paths. Consumer checks verify only declared runtime dependencies, MIT,
public symbols and PSR-4 provenance. CI PHP 8.4 runs both suites and Composer/platform/strict PSR checks.
Executable examples and option details: [README](../../README.md).
