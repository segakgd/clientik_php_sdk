# Clientik PHP SDK

PHP-библиотека для публичного API CRM Клиентик (Clientik): подключение компаний через OAuth 2.0 + PKCE, запись
клиентов, проверка вебхуков.

- обмен кода, хранение и автообновление токенов (с защитой от гонки параллельных обновлений);
- повторы при `429` (по `Retry-After`), `5xx` и обрыве сети;
- автоматический `Idempotency-Key` при создании записи — повтор не создаст дубль;
- типизированные модели и исключения по ключу ошибки;
- проверка подписи вебхуков.

PHP 8.1+, любой HTTP-клиент PSR-18 (Guzzle, Symfony HttpClient…).

## Установка

```bash
composer require clientik/sdk guzzlehttp/guzzle
```

HTTP-клиент и фабрики PSR-17 находятся автоматически (`php-http/discovery`), их можно передать и явно.

## Подключение компании

Приложение регистрируется в Клиентике в разделе «Для разработчиков»: там `client_id`, секрет, redirect URI и
«Адрес подключения» (`installUrl`) — на него ведёт кнопка «Подключить» в каталоге.

```php
use Clientik\Sdk\Clientik;
use Clientik\Sdk\ClientikConfig;
use Clientik\Sdk\OAuth\AuthorizationRequest;
use Clientik\Sdk\Scope;
use Clientik\Sdk\Token\FileTokenStorage;

$clientik = new Clientik(
    new ClientikConfig(
        clientId: getenv('CLIENTIK_CLIENT_ID'),
        clientSecret: getenv('CLIENTIK_CLIENT_SECRET'),
        redirectUri: 'https://partner.example.com/callback',
    ),
    new FileTokenStorage(__DIR__ . '/var/tokens'), // или своя реализация TokenStorage (БД, Redis)
);

// installUrl: отправить владельца компании на экран согласия
$request = $clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ, Scope::APPOINTMENTS_WRITE]);
$_SESSION['clientik'] = $request->toArray();
header('Location: ' . $request->url);

// redirect URI: проверить state, обменять код, сохранить токены
$connection = $clientik->oauth()->handleCallback($_GET, AuthorizationRequest::fromArray($_SESSION['clientik']));
$connection->installationKey;        // id подключения — по нему дальше работать с API
$connection->installation->companyId;
```

`handleCallback()` бросает `InvalidStateException` (чужой `state`), `AccessDeniedException` (владелец отказал) и
`OAuthException` (прочие ошибки OAuth).

## Запись клиента

```php
use Clientik\Sdk\Model\NewAppointment;

$api = $clientik->api($installationKey);

$services = $api->services();
$employees = $api->employees($serviceId);          // пусто — компания не даёт выбирать мастера
$dates = $api->bookingDates($serviceId);           // ['2026-12-02', …] в часовом поясе компании
$slots = $api->bookingSlots($serviceId, $dates[0]); // DateTimeImmutable в UTC

$appointment = $api->createAppointment(new NewAppointment(
    serviceId: $serviceId,
    scheduledAt: $slots[0],
    clientName: 'Анна',
    clientPhone: '+447700900123',
));

$api->cancelAppointment($appointment->id, 'Клиент передумал');
```

Свой `Idempotency-Key` (например, id заказа) — вторым аргументом `createAppointment()`: тогда дубль не создаст и
повтор вашим кодом.

Отслеживание изменений без вебхуков:

```php
foreach ($api->iterateAppointments(updatedSince: $lastSeenUpdatedAt) as $appointment) {
    // …
}
```

## Токены

Access-токен живёт час, refresh-токен — 90 дней и одноразовый. SDK обновляет токены сам — заранее и после
`401 invalid_token` — и сохраняет новую пару в `TokenStorage`. Если два процесса обновили токен одновременно,
проигравший возьмёт пару победителя из хранилища, поэтому хранилище должно быть общим для всех процессов.

Храните токены зашифрованными — это доступ к данным компании.

Пользователь отключил интеграцию у вас:

```php
$clientik->oauth()->disconnect($installationKey); // отозвать токены и удалить из хранилища
```

## Вебхуки

```php
use Clientik\Sdk\Exception\InvalidWebhookSignatureException;
use Clientik\Sdk\Webhook\WebhookEventType;

try {
    $event = $clientik->webhooks(getenv('CLIENTIK_WEBHOOK_SECRET'))->verify(
        file_get_contents('php://input'),
        $_SERVER['HTTP_X_CLIENTIK_SIGNATURE'] ?? '',
    );
} catch (InvalidWebhookSignatureException) {
    http_response_code(400);
    exit;
}

// $event->id одинаков у повторов доставки — обрабатывайте событие один раз
match ($event->type) {
    WebhookEventType::APPOINTMENT_CANCELLED => markCancelled($event->appointment()),
    WebhookEventType::INSTALLATION_UNINSTALLED => forget($event->installationKey()),
    default => null, // незнакомые типы пропускать
};

http_response_code(204); // ответить 2xx за 10 секунд, тяжёлое — в очередь
```

Для PSR-7 — `verifyRequest($request)`. Подпись старше 5 минут отклоняется.

## Ошибки

Все исключения — наследники `ClientikException`. Ошибки API — `ApiException` с `$statusCode`, `$errorKey` и `$body`:

| Исключение | Когда |
|---|---|
| `BadRequestException` | 400: время занято, услуга недоступна, запись нельзя отменить |
| `AuthenticationException` | 401 или нет токенов. `requiresReconnect()` — нужно ли заново пройти экран согласия |
| `InsufficientScopeException` | 403: у подключения нет права |
| `NotFoundException` | 404: записи нет или она чужая |
| `ConflictException` | 409: запрос с тем же Idempotency-Key всё ещё выполняется |
| `ValidationException` | 422: `fieldErrors()` — ошибки по полям |
| `RateLimitException` | 429 после повторов: `$retryAfter` |
| `ServerException` | 5xx после повторов |
| `TransportException` | сеть недоступна после повторов |
| `OAuthException` | ошибки выдачи токенов: `$error` по RFC 6749 |

Статус записи — enum `AppointmentStatus`; если API вернёт новый, неизвестный SDK статус, `$status` будет `null`, а
значение — в `$rawStatus`.

## Настройки

```php
new ClientikConfig(
    clientId: '…',
    clientSecret: '…',
    redirectUri: '…',
    baseUrl: 'https://clientik.ru',  // экран согласия
    apiBaseUrl: null,                // API, если на другом адресе
    maxRetries: 3,
    maxRetryAfterSeconds: 60,        // при Retry-After дольше — сразу RateLimitException
);
```

Паузы между повторами — через `Sleeper` (по умолчанию `sleep()`); в воркерах на корутинах передайте свой.

## Пример приложения

`examples/booking-app` — онлайн-запись партнёра: подключение компании, пошаговая запись, отмена, вебхуки.
Там же `smoke-test.php` — сквозная проверка на живом Клиентике. См. [examples/booking-app/README.md](examples/booking-app/README.md).

## Разработка

```bash
composer install
composer test      # PHPUnit
composer analyse   # PHPStan, уровень 8
```

`tests/Fixtures/openapi-v1.json` — снимок спецификации API (`/cl/api/v1/openapi.json`). `OpenApiContractTest`
падает, если в API появилась ручка без метода SDK или поле, которое SDK теряет: обновите снимок и SDK вместе.
