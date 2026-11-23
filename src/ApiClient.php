<?php

declare(strict_types=1);

namespace Clientik\Sdk;

use Clientik\Sdk\Exception\ApiException;
use Clientik\Sdk\Exception\AuthenticationException;
use Clientik\Sdk\Exception\ClientikException;
use Clientik\Sdk\Exception\OAuthException;
use Clientik\Sdk\Http\ErrorMapper;
use Clientik\Sdk\Http\Json;
use Clientik\Sdk\Http\RealSleeper;
use Clientik\Sdk\Http\Sleeper;
use Clientik\Sdk\Http\Transport;
use Clientik\Sdk\Model\Appointment;
use Clientik\Sdk\Model\AppointmentPage;
use Clientik\Sdk\Model\Branch;
use Clientik\Sdk\Model\Company;
use Clientik\Sdk\Model\DateFormat;
use Clientik\Sdk\Model\Employee;
use Clientik\Sdk\Model\Installation;
use Clientik\Sdk\Model\NewAppointment;
use Clientik\Sdk\Model\Service;
use Clientik\Sdk\OAuth\OAuthClient;
use Clientik\Sdk\Token\TokenSet;
use Clientik\Sdk\Token\TokenStorage;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Generator;
use JsonException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Random\RandomException;
use stdClass;

/**
 * API v1 от имени одного подключения (компании). Токены берёт из хранилища и обновляет сам: заранее — если
 * access-токен истекает в ближайшую минуту, и один раз после 401 invalid_token.
 *
 * Все методы бросают ClientikException: ApiException (и наследники по коду ответа), TransportException.
 */
final class ApiClient
{
    private const REFRESH_LEEWAY_SECONDS = 60;

    /** Паузы, в которые ждём пару от параллельного процесса, прежде чем считать refresh-токен отозванным. */
    private const REFRESH_RACE_WAITS_SECONDS = [1, 2];

    public function __construct(
        private readonly string $installationKey,
        private readonly ClientikConfig $config,
        private readonly Transport $transport,
        private readonly OAuthClient $oauthClient,
        private readonly TokenStorage $tokenStorage,
        private readonly ClockInterface $clock,
        private readonly Sleeper $sleeper = new RealSleeper(),
    ) {}

    /**
     * Подключение, к которому относится токен: компания и действующие права.
     *
     * @throws JsonException
     *
     * @throws Exception
     */
    public function installation(): Installation
    {
        return Installation::fromArray(
            $this->getObject('/cl/api/v1/installation')
        );
    }

    /** Право company.read.
     *
     * @throws JsonException
     */
    public function company(): Company
    {
        return Company::fromArray(
            $this->getObject('/cl/api/v1/company')
        );
    }

    /**
     * Право company.read.
     *
     * @return Branch[]
     *
     * @throws JsonException
     */
    public function branches(): array
    {
        return array_map(
            static fn (array $item): Branch => Branch::fromArray($item),
            $this->getObject('/cl/api/v1/branches')
        );
    }

    /**
     * Услуги, доступные для онлайн-записи. Право company.read.
     *
     * @return Service[]
     *
     * @throws JsonException
     */
    public function services(): array
    {
        return array_map(
            static fn (array $item): Service => Service::fromArray($item),
            $this->getObject('/cl/api/v1/services')
        );
    }

    /**
     * Мастера, которых можно выбрать для услуги. Пустой список — компания не даёт выбирать мастера, записывайте
     * без employeeId. Право company.read.
     *
     * @return Employee[]
     *
     * @throws JsonException
     */
    public function employees(int $serviceId): array
    {
        return array_map(
            static fn (array $item): Employee => Employee::fromArray($item),
            $this->getObject('/cl/api/v1/employees', ['serviceId' => $serviceId]),
        );
    }

    /**
     * Дни со свободным временем, Y-m-d в часовом поясе компании. Право appointments.read.
     *
     * @return string[]
     *
     * @throws JsonException
     */
    public function bookingDates(int $serviceId, ?int $employeeId = null): array
    {
        return array_map(
            'strval',
            $this->getObject(
                '/cl/api/v1/booking/dates',
                [
                    'serviceId' => $serviceId,
                    'employeeId' => $employeeId,
                ]
            )
        );
    }

    /**
     * Свободное время начала записи в день `$date` (Y-m-d в часовом поясе компании). Право appointments.read.
     *
     * @return DateTimeImmutable[] время в UTC — передавайте его в NewAppointment как есть
     *
     * @throws Exception
     */
    public function bookingSlots(
        int $serviceId,
        DateTimeInterface|string $date,
        ?int $employeeId = null
    ): array {
        $day = $date instanceof DateTimeInterface
            ? $date->format('Y-m-d')
            : $date;

        $slots = $this->getObject(
            '/cl/api/v1/booking/slots',
            [
                'serviceId' => $serviceId,
                'date' => $day,
                'employeeId' => $employeeId,
            ]
        );

        return array_map(
            static fn (string $slot): DateTimeImmutable => new DateTimeImmutable($slot),
            $slots,
        );
    }

    /**
     * Свои записи приложения в компании, по id. `$updatedSince` — только созданные или изменённые с этого момента:
     * сохраните наибольший updatedAt и передавайте его при следующем опросе. Право appointments.read.
     *
     * @param int|null $limit до 100
     *
     * @throws Exception
     */
    public function appointments(
        ?DateTimeInterface $updatedSince = null,
        ?int $page = null,
        ?int $limit = null
    ): AppointmentPage {
        return AppointmentPage::fromArray($this->getObject('/cl/api/v1/appointments', [
            'updatedSince' => DateFormat::format($updatedSince),
            'page' => $page,
            'limit' => $limit,
        ]));
    }

    /**
     * Все свои записи постранично.
     *
     * @return Generator<int, Appointment>
     *
     * @throws Exception
     */
    public function iterateAppointments(
        ?DateTimeInterface $updatedSince = null,
        int $limit = 100,
    ): Generator {
        $page = 1;

        do {
            $result = $this->appointments(
                updatedSince: $updatedSince,
                page: $page,
                limit: $limit,
            );

            foreach ($result->items as $appointment) {
                yield $appointment->id => $appointment;
            }

            $page = $result->paginate->nextPage;
        } while (!is_null($page));
    }

    /**
     * Право appointments.read.
     *
     * @throws Exception
     */
    public function appointment(int $appointmentId): Appointment
    {
        return Appointment::fromArray(
            data: $this->getObject('/cl/api/v1/appointments/' . $appointmentId)
        );
    }

    /**
     * Записать клиента. Право appointments.write.
     *
     * Idempotency-Key: если не передан — SDK создаёт свой и повторяет запрос с ним при обрыве и 5xx, так что
     * дубль не появится. Свой ключ (например, id заказа у вас) защищает и от повтора вашим кодом.
     *
     * @throws Exception
     */
    public function createAppointment(NewAppointment $appointment, ?string $idempotencyKey = null): Appointment
    {
        $response = $this->request(
            method: 'POST',
            path: '/cl/api/v1/appointments',
            body: $appointment->toArray(),
            headers: [
                'Idempotency-Key' => $idempotencyKey ?? self::uuid(),
            ]
        );

        return Appointment::fromArray(Json::decode($response));
    }

    /**
     * Отменить свою запись. Повторная отмена — не ошибка. Право appointments.write.
     *
     * @throws Exception
     */
    public function cancelAppointment(int $appointmentId, ?string $reason = null): Appointment
    {
        $response = $this->request(
            method: 'POST',
            path: '/cl/api/v1/appointments/' . $appointmentId . '/cancel',
            body: is_null($reason)
                ? []
                : ['reason' => $reason]
        );

        return Appointment::fromArray(Json::decode($response));
    }

    /**
     * @param array<string, scalar|null> $query
     *
     * @return array<mixed>
     *
     * @throws JsonException
     */
    private function getObject(string $path, array $query = []): array
    {
        return Json::decode($this->request(
            method: 'GET',
            path: $path,
            query: $query,
        ));
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array<string, mixed>|null  $body
     * @param array<string, string>      $headers
     *
     * @throws ClientikException|JsonException|ApiException
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        array $headers = []
    ): ResponseInterface {
        $tokens = $this->tokenStorage->get($this->installationKey);

        if (is_null($tokens)) {
            throw new AuthenticationException(
                "Нет токенов подключения «{$this->installationKey}» — проведите владельца через экран согласия",
                0,
                'tokens_not_found'
            );
        }

        if ($tokens->expiresWithin($this->clock->now(), self::REFRESH_LEEWAY_SECONDS)) {
            $tokens = $this->refreshTokens($tokens);
        }

        $query = array_filter($query, static fn (mixed $value): bool => !is_null($value));
        $queries = $query === []
            ? ''
            : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $url = $this->config->apiBaseUrl . $path . $queries;

        if (!is_null($body)) {
            $headers['Content-Type'] = 'application/json';
        }

        $encodedBody = is_null($body)
            ? null
            : Json::encode($body === [] ? new stdClass() : $body);

        $response = $this->send(
            method: $method,
            url: $url,
            headers: $headers,
            body: $encodedBody,
            tokens: $tokens,
        );

        if ($response->getStatusCode() === 401 && self::errorKey($response) === 'invalid_token') {
            $response = $this->send(
                method: $method,
                url: $url,
                headers: $headers,
                body: $encodedBody,
                tokens: $this->refreshTokens($tokens),
            );
        }

        if ($response->getStatusCode() >= 300) {
            throw ErrorMapper::fromResponse($response);
        }

        return $response;
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        TokenSet $tokens
    ): ResponseInterface {
        return $this->transport->send(
            method: $method,
            url: $url,
            headers: ['Authorization' => 'Bearer ' . $tokens->accessToken] + $headers,
            body: $body,
        );
    }

    /**
     * Обновить токены и сохранить. Refresh-токен одноразовый: если параллельный процесс уже обновил его, получим
     * invalid_grant — тогда берём пару, которую тот процесс сохранил в хранилище.
     */
    private function refreshTokens(TokenSet $stale): TokenSet
    {
        try {
            $fresh = $this->oauthClient->refresh($stale->refreshToken);
        } catch (OAuthException $exception) {
            if ($exception->error === 'invalid_grant') {
                $stored = $this->awaitTokensSavedByAnotherProcess($stale);

                if (!is_null($stored)) {
                    return $stored;
                }
            }

            $key = in_array($exception->error, ['invalid_grant', 'invalid_client'], true)
                ? $exception->error
                : 'token_refresh_failed';

            throw new AuthenticationException(
                $exception->getMessage(),
                $exception->statusCode,
                $key,
                [],
                $exception,
            );
        }

        $this->tokenStorage->save($this->installationKey, $fresh);

        return $fresh;
    }

    /**
     * Параллельный процесс мог уже обменять refresh-токен на сервере, но ещё не сохранить новую пару — ждём её
     * немного. null — пара так и не появилась: refresh-токен действительно отозван.
     */
    private function awaitTokensSavedByAnotherProcess(TokenSet $stale): ?TokenSet
    {
        foreach ([0, ...self::REFRESH_RACE_WAITS_SECONDS] as $waitSeconds) {
            if ($waitSeconds > 0) {
                $this->sleeper->sleep($waitSeconds);
            }

            $stored = $this->tokenStorage->get($this->installationKey);

            if (!is_null($stored) && $stored->refreshToken !== $stale->refreshToken) {
                return $stored;
            }
        }

        return null;
    }

    private static function errorKey(ResponseInterface $response): ?string
    {
        $key = Json::decode($response)['key'] ?? null;

        return is_string($key) ? $key : null;
    }

    /**
     * @throws RandomException
     */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
