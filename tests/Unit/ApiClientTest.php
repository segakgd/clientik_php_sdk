<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Unit;

use Clientik\Sdk\Exception\ApiException;
use Clientik\Sdk\Exception\AuthenticationException;
use Clientik\Sdk\Exception\BadRequestException;
use Clientik\Sdk\Exception\InsufficientScopeException;
use Clientik\Sdk\Exception\NotFoundException;
use Clientik\Sdk\Exception\RateLimitException;
use Clientik\Sdk\Exception\ServerException;
use Clientik\Sdk\Exception\TransportException;
use Clientik\Sdk\Exception\ValidationException;
use Clientik\Sdk\Model\AppointmentStatus;
use Clientik\Sdk\Model\NewAppointment;
use Clientik\Sdk\Tests\Support\SdkTestCase;
use DateTimeImmutable;
use Http\Client\Exception\NetworkException;
use Http\Message\RequestMatcher\CallbackRequestMatcher;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * @internal
 */
final class ApiClientTest extends SdkTestCase
{
    public function testRequestCarriesAccessToken(): void
    {
        $this->storeTokens();
        $this->queueJson(200, ['id' => 7, 'name' => 'Барбершоп', 'timeZone' => 'Europe/London', 'address' => null]);

        $company = $this->clientik->api(self::INSTALLATION_KEY)->company();

        self::assertSame('GET', $this->lastRequest()->getMethod());
        self::assertSame('https://api.example.com/cl/api/v1/company', (string) $this->lastRequest()->getUri());
        self::assertSame('Bearer access-1', $this->lastRequest()->getHeaderLine('Authorization'));
        self::assertSame('application/json', $this->lastRequest()->getHeaderLine('Accept'));
        self::assertStringStartsWith('clientik-php-sdk/', $this->lastRequest()->getHeaderLine('User-Agent'));
        self::assertSame('Europe/London', $company->timeZone);
        self::assertNull($company->address);
    }

    public function testUnknownInstallationFailsWithoutRequest(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Нет токенов подключения «404»');

        try {
            $this->clientik->api('404')->company();
        } finally {
            self::assertSame([], $this->sentRequests());
        }
    }

    public function testExpiredTokenIsRefreshedBeforeRequest(): void
    {
        $this->storeTokens(expiresAt: '2026-12-01T10:00:30Z');
        $this->queueJson(200, self::tokenResponse('access-2', 'refresh-2'));
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->branches();

        [$refreshRequest, $apiRequest] = $this->sentRequests();
        self::assertSame('refresh-1', $this->formOf($refreshRequest)['refresh_token']);
        self::assertSame('Bearer access-2', $apiRequest->getHeaderLine('Authorization'));
        self::assertSame('refresh-2', $this->tokenStorage->get(self::INSTALLATION_KEY)?->refreshToken, 'Новый refresh-токен сохранён');
    }

    public function testRejectedTokenIsRefreshedOnce(): void
    {
        $this->storeTokens();
        $this->queueJson(401, ['message' => 'Токен недействителен', 'key' => 'invalid_token']);
        $this->queueJson(200, self::tokenResponse('access-2', 'refresh-2'));
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertCount(3, $this->sentRequests());
        self::assertSame('Bearer access-2', $this->lastRequest()->getHeaderLine('Authorization'));
    }

    public function testRejectedAfterRefreshIsNotRetriedForever(): void
    {
        $this->storeTokens();
        $this->queueJson(401, ['message' => 'Токен недействителен', 'key' => 'invalid_token']);
        $this->queueJson(200, self::tokenResponse('access-2', 'refresh-2'));
        $this->queueJson(401, ['message' => 'Токен недействителен', 'key' => 'invalid_token']);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
            self::fail('Ожидалась ошибка');
        } catch (AuthenticationException $exception) {
            self::assertSame('invalid_token', $exception->errorKey);
            self::assertCount(3, $this->sentRequests());
        }
    }

    public function testBlockedAppIsNotRefreshed(): void
    {
        $this->storeTokens();
        $this->queueJson(401, ['message' => 'Приложение заблокировано', 'key' => 'app_blocked']);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
            self::fail('Ожидалась ошибка');
        } catch (AuthenticationException $exception) {
            self::assertSame('app_blocked', $exception->errorKey);
            self::assertFalse($exception->requiresReconnect(), 'Блокировка — не повод заново проходить согласие');
            self::assertCount(1, $this->sentRequests());
        }
    }

    public function testRevokedRefreshTokenAsksForReconnect(): void
    {
        $this->storeTokens(expiresAt: '2026-12-01T09:00:00Z');
        $this->queueJson(400, ['error' => 'invalid_grant', 'error_description' => 'Токен отозван', 'message' => 'Токен отозван']);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
            self::fail('Ожидалась ошибка');
        } catch (AuthenticationException $exception) {
            self::assertTrue($exception->requiresReconnect());
            self::assertSame('invalid_grant', $exception->errorKey);
        }
    }

    public function testRefreshRaceUsesTokensSavedByAnotherProcess(): void
    {
        // Два процесса обновляют токен одновременно. Refresh-токен одноразовый: первый процесс успел и сохранил
        // новую пару, второй получает invalid_grant — и должен взять пару первого, а не падать.
        $this->storeTokens(expiresAt: '2026-12-01T09:00:00Z');
        $this->httpClient->on(
            new CallbackRequestMatcher(static fn (RequestInterface $request): bool => str_ends_with($request->getUri()->getPath(), '/oauth/token')),
            function (): ResponseInterface {
                $this->storeTokens('access-other', 'refresh-other', '2026-12-01T11:00:00Z');

                return new Response(400, ['Content-Type' => 'application/json'], '{"error":"invalid_grant","message":"Токен отозван"}');
            },
        );
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertSame('Bearer access-other', $this->lastRequest()->getHeaderLine('Authorization'));
        self::assertSame('refresh-other', $this->tokenStorage->get(self::INSTALLATION_KEY)?->refreshToken);
    }

    public function testRefreshRaceWaitsForAnotherProcessToSaveTokens(): void
    {
        // Первый процесс уже обменял refresh-токен на сервере, но ещё не сохранил новую пару: второй получает
        // invalid_grant раньше, чем пара появится в хранилище. Нужно подождать её, а не требовать переподключения.
        $this->storeTokens(expiresAt: '2026-12-01T09:00:00Z');
        $this->queueJson(400, ['error' => 'invalid_grant', 'message' => 'Токен отозван']);
        $this->queueJson(200, []);
        $this->sleeper->onSleep = function (): void {
            $this->storeTokens('access-other', 'refresh-other', '2026-12-01T11:00:00Z');
        };

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertSame([1], $this->sleeper->sleeps);
        self::assertSame('Bearer access-other', $this->lastRequest()->getHeaderLine('Authorization'));
    }

    public function testRevokedRefreshTokenGivesUpAfterWaiting(): void
    {
        $this->storeTokens(expiresAt: '2026-12-01T09:00:00Z');
        $this->queueJson(400, ['error' => 'invalid_grant', 'message' => 'Токен отозван']);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
            self::fail('Ожидалась ошибка');
        } catch (AuthenticationException $exception) {
            self::assertSame('invalid_grant', $exception->errorKey);
            self::assertSame([1, 2], $this->sleeper->sleeps);
        }
    }

    public function testRateLimitWaitsRetryAfter(): void
    {
        $this->storeTokens();
        $this->queueJson(429, ['message' => 'Слишком много запросов', 'key' => 'rate_limit_exceeded'], ['Retry-After' => '7']);
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertSame([7], $this->sleeper->sleeps);
    }

    public function testRateLimitBeyondPatienceIsThrown(): void
    {
        $this->storeTokens();
        $this->queueJson(429, ['message' => 'Слишком много запросов', 'key' => 'rate_limit_exceeded'], ['Retry-After' => '600']);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
            self::fail('Ожидалась ошибка');
        } catch (RateLimitException $exception) {
            self::assertSame(600, $exception->retryAfter);
            self::assertSame([], $this->sleeper->sleeps);
        }
    }

    public function testRetriesAreLimited(): void
    {
        $this->storeTokens();

        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $this->queueJson(429, ['message' => 'Слишком много запросов', 'key' => 'rate_limit_exceeded'], ['Retry-After' => '1']);
        }

        $this->expectException(RateLimitException::class);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->services();
        } finally {
            self::assertCount(4, $this->sentRequests(), 'Первая попытка и три повтора');
        }
    }

    public function testServerErrorIsRetriedWithBackoff(): void
    {
        $this->storeTokens();
        $this->queueJson(503, null);
        $this->queueJson(502, null);
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertSame([1, 2], $this->sleeper->sleeps);
    }

    public function testPersistentServerErrorIsThrown(): void
    {
        $this->storeTokens();

        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $this->queueJson(500, ['message' => 'Внутренняя ошибка', 'key' => 'internal_error']);
        }

        $this->expectException(ServerException::class);

        $this->clientik->api(self::INSTALLATION_KEY)->services();
    }

    public function testNetworkErrorIsRetried(): void
    {
        $this->storeTokens();
        $this->httpClient->addException(new NetworkException('Обрыв', new Request('GET', '/')));
        $this->queueJson(200, []);

        $this->clientik->api(self::INSTALLATION_KEY)->services();

        self::assertCount(2, $this->sentRequests());
    }

    public function testPersistentNetworkErrorIsWrapped(): void
    {
        $this->storeTokens();

        for ($attempt = 0; $attempt < 4; ++$attempt) {
            $this->httpClient->addException(new NetworkException('Обрыв', new Request('GET', '/')));
        }

        $this->expectException(TransportException::class);

        $this->clientik->api(self::INSTALLATION_KEY)->services();
    }

    public function testCreateAppointmentAddsIdempotencyKeyAndKeepsItOnRetry(): void
    {
        $this->storeTokens();
        $this->httpClient->addException(new NetworkException('Обрыв', new Request('POST', '/')));
        $this->queueJson(409, ['message' => 'Запрос ещё выполняется', 'key' => 'idempotency_key_in_progress']);
        $this->queueJson(201, self::appointmentResponse());

        $appointment = $this->clientik->api(self::INSTALLATION_KEY)->createAppointment(new NewAppointment(
            serviceId: 15,
            scheduledAt: new DateTimeImmutable('2026-12-02T12:00:00+03:00'),
            clientName: 'Анна',
            clientPhone: '+447700900123',
        ));

        $requests = $this->sentRequests();
        self::assertCount(3, $requests);
        $key = $requests[0]->getHeaderLine('Idempotency-Key');
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $key);
        self::assertSame([$key, $key, $key], array_map(static fn ($request): string => $request->getHeaderLine('Idempotency-Key'), $requests));

        self::assertSame('POST', $requests[0]->getMethod());
        self::assertSame('https://api.example.com/cl/api/v1/appointments', (string) $requests[0]->getUri());
        self::assertSame('application/json', $requests[0]->getHeaderLine('Content-Type'));
        self::assertSame([
            'serviceId' => 15,
            'scheduledAt' => '2026-12-02T09:00:00Z',
            'clientName' => 'Анна',
            'clientPhone' => '+447700900123',
        ], $this->jsonOf($requests[0]));

        self::assertSame(1001, $appointment->id);
        self::assertSame(AppointmentStatus::Planned, $appointment->status);
    }

    public function testCreateAppointmentWithOwnKeyAndOptionalFields(): void
    {
        $this->storeTokens();
        $this->queueJson(201, self::appointmentResponse());

        $this->clientik->api(self::INSTALLATION_KEY)->createAppointment(new NewAppointment(
            serviceId: 15,
            scheduledAt: '2026-12-02T09:00:00Z',
            clientName: 'Анна',
            clientPhone: '+447700900123',
            comment: 'Без опозданий',
            employeeId: 3,
        ), idempotencyKey: 'order-77');

        self::assertSame('order-77', $this->lastRequest()->getHeaderLine('Idempotency-Key'));
        self::assertSame('Без опозданий', $this->jsonOf($this->lastRequest())['comment']);
        self::assertSame(3, $this->jsonOf($this->lastRequest())['employeeId']);
    }

    public function testValidationErrorsArePerField(): void
    {
        $this->storeTokens();
        $this->queueJson(422, [
            'message' => 'Неверный телефон',
            'key' => 'validation_failed',
            'errors' => [['field' => 'clientPhone', 'message' => 'Неверный телефон']],
        ]);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->createAppointment(new NewAppointment(15, '2026-12-02T09:00:00Z', 'Анна', '1'));
            self::fail('Ожидалась ошибка');
        } catch (ValidationException $exception) {
            self::assertSame(['clientPhone' => 'Неверный телефон'], $exception->fieldErrors());
            self::assertSame(422, $exception->statusCode);
            self::assertCount(1, $this->sentRequests(), 'Ошибки клиента не повторяются');
        }
    }

    /**
     * @return iterable<string, array{int, string, class-string<ApiException>}>
     */
    public static function errorMapping(): iterable
    {
        yield 'занято' => [400, 'slot_unavailable', BadRequestException::class];
        yield 'нет права' => [403, 'insufficient_scope', InsufficientScopeException::class];
        yield 'чужая запись' => [404, 'appointment_not_found', NotFoundException::class];
        yield 'неизвестный ключ' => [418, 'teapot', ApiException::class];
    }

    /**
     * @param class-string<ApiException> $exceptionClass
     */
    #[DataProvider('errorMapping')]
    public function testErrorsAreTyped(int $status, string $key, string $exceptionClass): void
    {
        $this->storeTokens();
        $this->queueJson($status, ['message' => 'Текст ошибки', 'key' => $key]);

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->appointment(1001);
            self::fail('Ожидалась ошибка');
        } catch (ApiException $exception) {
            self::assertInstanceOf($exceptionClass, $exception);
            self::assertSame($key, $exception->errorKey);
            self::assertSame('Текст ошибки', $exception->getMessage());
        }
    }

    public function testNonJsonErrorStillThrowsApiException(): void
    {
        $this->storeTokens();
        $this->httpClient->addResponse(new Response(404, ['Content-Type' => 'text/html'], '<html>'));

        try {
            $this->clientik->api(self::INSTALLATION_KEY)->appointment(1);
            self::fail('Ожидалась ошибка');
        } catch (NotFoundException $exception) {
            self::assertSame('not_found', $exception->errorKey);
        }
    }

    public function testCancelAppointment(): void
    {
        $this->storeTokens();
        $this->queueJson(200, self::appointmentResponse(1001, 'cancelled'));

        $appointment = $this->clientik->api(self::INSTALLATION_KEY)->cancelAppointment(1001, 'Клиент передумал');

        self::assertSame('https://api.example.com/cl/api/v1/appointments/1001/cancel', (string) $this->lastRequest()->getUri());
        self::assertSame(['reason' => 'Клиент передумал'], $this->jsonOf($this->lastRequest()));
        self::assertSame(AppointmentStatus::Cancelled, $appointment->status);
    }

    public function testBookingQueries(): void
    {
        $this->storeTokens();
        $this->queueJson(200, ['2026-12-02', '2026-12-03']);
        $this->queueJson(200, ['2026-12-02T09:00:00Z', '2026-12-02T09:30:00Z']);
        $this->queueJson(200, [['id' => 3, 'name' => 'Иван']]);

        $api = $this->clientik->api(self::INSTALLATION_KEY);
        $dates = $api->bookingDates(serviceId: 15, employeeId: 3);
        $datesUri = (string) $this->lastRequest()->getUri();
        $slots = $api->bookingSlots(serviceId: 15, date: new DateTimeImmutable('2026-12-02'));
        $slotsUri = (string) $this->lastRequest()->getUri();
        $employees = $api->employees(serviceId: 15);

        self::assertSame('https://api.example.com/cl/api/v1/booking/dates?serviceId=15&employeeId=3', $datesUri);
        self::assertSame(['2026-12-02', '2026-12-03'], $dates);
        self::assertSame('https://api.example.com/cl/api/v1/booking/slots?serviceId=15&date=2026-12-02', $slotsUri);
        self::assertSame('2026-12-02T09:30:00+00:00', $slots[1]->format(DATE_ATOM));
        self::assertSame('https://api.example.com/cl/api/v1/employees?serviceId=15', (string) $this->lastRequest()->getUri());
        self::assertSame('Иван', $employees[0]->name);
    }

    public function testAppointmentsPageAndIteration(): void
    {
        $this->storeTokens();
        $paginate = static fn (int $page, ?int $next): array => [
            'currentPage' => $page, 'lastPage' => 2, 'nextPage' => $next, 'prevPage' => $page > 1 ? $page - 1 : null,
            'totalItems' => 3, 'totalPages' => 2,
        ];
        $this->queueJson(200, ['items' => [self::appointmentResponse(1), self::appointmentResponse(2)], 'paginate' => $paginate(1, 2)]);
        $this->queueJson(200, ['items' => [self::appointmentResponse(3, 'done')], 'paginate' => $paginate(2, null)]);

        $ids = [];

        foreach ($this->clientik->api(self::INSTALLATION_KEY)->iterateAppointments(new DateTimeImmutable('2026-12-01T08:00:00+01:00'), limit: 2) as $appointment) {
            $ids[] = $appointment->id;
        }

        self::assertSame([1, 2, 3], $ids);
        [$first, $second] = $this->sentRequests();
        self::assertSame('https://api.example.com/cl/api/v1/appointments?updatedSince=2026-12-01T07%3A00%3A00Z&page=1&limit=2', (string) $first->getUri());
        self::assertStringContainsString('page=2', (string) $second->getUri());
    }

    public function testUnknownStatusDoesNotBreakParsing(): void
    {
        $this->storeTokens();
        $this->queueJson(200, self::appointmentResponse(1, 'rescheduled_by_ai') + ['newField' => true]);

        $appointment = $this->clientik->api(self::INSTALLATION_KEY)->appointment(1);

        self::assertNull($appointment->status);
        self::assertSame('rescheduled_by_ai', $appointment->rawStatus);
    }
}
