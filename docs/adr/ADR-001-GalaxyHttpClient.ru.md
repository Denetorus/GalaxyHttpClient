# ADR-001 — GalaxyHttpClient

Статус: Accepted
Дата: 2026-11-28

[English](ADR-001-GalaxyHttpClient.md)

## Ответственность

GalaxyHttpClient — самостоятельный синхронный буферизующий HTTP-транспорт. Требует PHP >=8.4, ext-curl,
denetorus/galaxy-result ^0.3.0. Composer: denetorus/galaxy-http-client; PSR-4 namespace Galaxy\HttpClient; MIT.
Нет зависимости от Application, контейнера, Validation или бизнес-API. Только тестам нужны proc_open,
локальные сокеты и ext-openssl. Пакетов разработки в зависимостях нет.

## Контракты

GHttpClient реализует Contract\HttpClientInterface::request(): HttpResponse и requestResult(): GResult.
Обёртки get/post/put/patch/delete используют обычный контракт. HTTP-статусы не вызывают исключения;
ошибки транспорта вызывают TransportException. HttpResponse readonly: status, карта имён заголовков к спискам,
body в байтах; getHeader не учитывает регистр. Сохраняется последний блок заголовков ответа.

Режим GResult использует `HttpResult::createFromResponse()` / `HttpResult::createFromTransportException()`. При HTTP-ответе data содержит status/headers/body,
включая HTTP-ошибки. При транспортной ошибке data пуст. Успех — только 2xx. Ошибки настройки/кодирования вызывают
исключения. JSON не разбирается и не интерпретируется как бизнес-ошибка. Коды приведены ниже; consoleCode равен 1,
context содержит category и curlCode/httpStatus без чувствительной транспортной диагностики.

| Код | Значение |
|---:|---|
| 100 | Соединение/DNS |
| 101 | Таймаут транспорта либо HTTP 408/504 |
| 102 | TLS |
| 103 | Другой транспорт |
| 104 | Политика/лимит redirect |
| 110 | HTTP 401/403 |
| 111 | HTTP 429 |
| 112 | HTTP 503 |
| 113 | Прочие HTTP 5xx |
| 114 | Другие non-2xx |

Диапазон компонента — 100–150; неиспользуемые коды не выдаются. Категории: timeout/unavailable/upstream_response.
Исходящие HTTP-статусы и раскрытие headers/body определяет приложение.

## Политика запросов

Опции: query, headers, json, form, body, connectTimeout, timeout, redirects, maxRedirects. Неизвестные ключи запрещены.
json/form/body взаимоисключающие по наличию. Query — RFC3986, form — RFC1738; явный Content-Type заменяет default.
Метод — непустые ASCII-буквы, приводится к верхнему регистру. URL абсолютный HTTP(S), с host, без credentials,
ASCII controls и пробелов. Имя заголовка — HTTP token; значение не содержит controls, кроме HTAB.

Таймауты соединения/общий — default 10/60 секунд. Переопределение: конечные положительные int/float <=2147483.647,
пересчитываются в миллисекунды. TLS peer/hostname verification нельзя выключить. CA/proxy берутся из cURL.
TransportException не раскрывает исходную диагностику cURL, URL, credentials, заголовки и тело.

Redirect по умолчанию выключен. При включении сохраняются scheme/host/effective port, неверные адреса отклоняются,
timeout общий. Max redirects — int 0..20, default 5. 301/302 POST и 303 non-HEAD превращаются в GET без заголовков
тела; 307/308 сохраняют метод/тело. Redirect — внутренний помощник политики переходов.

## Границы и проверки

Нет retry, cache, cookie jar, streaming, async, лимита размера ответа или интеграции с жизненным циклом приложения.
Доступ к адресам, авторизация и бизнес-интерпретация принадлежат приложению. Data не очищается для публичного возврата.

Исходный и независимо установленный пакеты проверяются на настоящих loopback HTTP/TLS и синтетических данных.
Installed-режим не подменяет автозагрузку исходниками. Consumer проверяет только заявленные runtime-зависимости,
MIT, публичные символы и PSR-4 provenance. CI PHP 8.4 запускает оба набора и Composer/platform/strict PSR.
Исполняемые примеры и детали опций: [README](../../README.ru.md).
