# GalaxyHttpClient

[English](README.md) · [ADR-001](docs/adr/ADR-001-GalaxyHttpClient.ru.md)

Самостоятельный синхронный cURL HTTP-клиент для PHP >=8.4. Namespace: `Galaxy\HttpClient`.
MIT. Copyright (c) 2026 Mylnikov Denis.

## Установка

Версия **0.1.0** доступна через [Packagist](https://packagist.org/packages/denetorus/galaxy-http-client):

```sh
composer require denetorus/galaxy-http-client:0.1.0
```

Требования и примеры ниже относятся к текущим исходникам. Опубликованная версия 0.1.0 использует GalaxyResult ^0.2.0 и метод `getCode()`.

Для работы нужны PHP >=8.4, ext-curl и GalaxyResult ^0.3.0 из Packagist. Result — обязательная зависимость Composer,
даже при использовании только обычных ответов. GalaxyApplication, GalaxyValidation, контейнер фреймворка и HTTP-сервер
библиотеке не требуются. Для тестов дополнительно нужны proc_open, локальные сокеты и ext-openssl для временного
самоподписанного сертификата. Пакетов разработки в зависимостях нет.

## Пример

Сохраните как example.php рядом с vendor. Запустите `php example.php URL`, указав тестовый HTTP endpoint.

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Galaxy\HttpClient\GHttpClient;

$url = $argv[1] ?? throw new InvalidArgumentException('Supply a test HTTP endpoint.');
$client = new GHttpClient(connectTimeout: 10, timeout: 60);
$response = $client->request('GET', $url, ['query' => ['page' => 1]]);
echo 'HTTP ', $response->status, PHP_EOL;

$result = $client->requestResult('POST', $url, ['json' => ['value' => 42]]);
echo 'Result ', $result->getBusinessCode(), ', console ', $result->getConsoleCode(), PHP_EOL;
```

Не передавайте секреты недоверенному endpoint. Данные ошибочного HTTP-ответа сохраняют исходные headers/body;
перед возвратом внешнему вызывающему выберите допустимые сведения.

## Два контракта результата

GHttpClient реализует Contract\HttpClientInterface:

```text
request(string $method, string $url, array $options = []): Response\HttpResponse
requestResult(string $method, string $url, array $options = []): Galaxy\Result\GResult
```

get/post/put/patch/delete($url, $options = []) — обёртки обычного request(). HttpResponse содержит readonly status,
headers (имена в нижнем регистре => списки строк) и body (байты). getHeader() ищет без учёта регистра.
Сохраняется последний блок заголовков. HTTP 4xx/5xx — обычные ответы; транспортные ошибки вызывают TransportException.
requestResult() превращает транспортные ошибки и non-2xx в ошибки GResult; ошибки конфигурации и кодирования JSON
по-прежнему вызывают исключения. Успех — только 2xx, включая пустой 204. При HTTP-ошибке data содержит status/headers/body,
при транспортной ошибке data пуст. JSON автоматически не разбирается; бизнес-ошибка внутри HTTP 200 — задача приложения.

## Опции и транспорт

| Опция | Контракт |
|---|---|
| query | Массив, RFC3986, добавляется перед fragment; вложенные массивы кодируются по правилам PHP |
| headers | Имя => строка/список строк; повторы сохраняются, control/CRLF-инъекции отклоняются |
| json | Любое кодируемое JSON-значение, включая null; Content-Type по умолчанию application/json |
| form | Массив application/x-www-form-urlencoded, RFC1738 |
| body | Исходные байты, включая пустую строку; Content-Type определяет вызывающий |
| connectTimeout / timeout | Конечные положительные секунды <=2147483.647, default 10/60, разрешение миллисекунды |
| redirects | bool, default false; true разрешает только исходные scheme/host/effective port |
| maxRedirects | int 0..20, default 5 |

json/form/body взаимоисключающие по наличию ключа, даже при null. Явные заголовки заменяют Content-Type по умолчанию.
Неверные опции/значения дают InvalidArgumentException, ошибка кодирования JSON — JsonException. Метод приводится
к верхнему регистру и допускает только непустые ASCII-буквы. URL — только абсолютные HTTP(S) без встроенных credentials.
TLS peer/hostname verification обязательны; отключающих опций и доступа к CURLOPT нет. CA/proxy настраиваются в PHP/cURL.

301/302 POST и 303 non-HEAD превращаются в GET без тела и его заголовков. 307/308 сохраняют метод/тело.
Общий timeout охватывает все переходы. Cross-origin и неверный redirect отклоняются до следующей отправки.
TransportException содержит ErrorKind (timeout/connection/tls/other) и curlCode; текст не включает URL, headers,
credentials, body или исходную диагностику cURL.

## Коды GResult

| Код | Значение |
|---:|---|
| 100 | Ошибка соединения/DNS |
| 101 | Транспортный таймаут либо HTTP 408/504 |
| 102 | Ошибка проверки/согласования TLS |
| 103 | Другая транспортная ошибка |
| 104 | Политика/лимит redirect |
| 110 | HTTP 401/403 |
| 111 | HTTP 429 |
| 112 | HTTP 503 |
| 113 | Прочие HTTP 5xx |
| 114 | Другие non-2xx |

Диапазон 100–150 закреплён за компонентом, прочие коды в нём не используются. Для ошибок consoleCode по умолчанию 1.
Контекст содержит category (timeout/unavailable/upstream_response) и curlCode либо httpStatus. Клиент не выбирает
исходящий HTTP-статус приложения. `HttpResult::createFromResponse()` / `HttpResult::createFromTransportException()` предоставляют ту же классификацию.

## Ограничения и проверки

Ответ буферизуется; ограничения размера, streaming, retry, cache, cookie jar и async нет. Доступ к адресам,
учётные данные, интерпретация конкретного API и отбор публичных сведений — ответственность приложения.

```sh
composer install --no-plugins --no-scripts
composer test
php tests/create-consumer.php CONSUMER_ROOT PACKAGE_ROOT
php tests/consumer.php CONSUMER_ROOT
php tests/run.php CONSUMER_ROOT/vendor/autoload.php --installed
```

Генератор создаёт локальный path-потребитель неопубликованного пакета; перед двумя последними командами установите
в нём зависимости Composer. GalaxyResult берётся из Packagist. --installed отключает source override автозагрузки.
Тесты используют реальные loopback HTTP и отклоняют недоверенный самоподписанный TLS endpoint, без внешних API.
Серверы, временные сертификаты и их журналы закрываются/удаляются тестами. CI PHP 8.4 повторяет source/consumer проверки,
Composer validation, platform requirements и strict optimized PSR-4.

Лицензия: [MIT](LICENSE).
