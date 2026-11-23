<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Unit;

use Clientik\Sdk\ApiClient;
use Clientik\Sdk\Model\NewAppointment;
use Clientik\Sdk\Tests\Support\SdkTestCase;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Сверка SDK со снимком спецификации API (tests/Fixtures/openapi-v1.json — копия docs/public-api/v1.json бэкенда).
 *
 * Падает, если в API появилась ручка без метода SDK, поле ответа, которое SDK теряет, или поле запроса, которое
 * SDK не умеет отправлять. Обновили API — обновите снимок и SDK.
 *
 * @internal
 */
final class OpenApiContractTest extends SdkTestCase
{
    /** @var array<string, mixed> */
    private static array $spec;

    public static function setUpBeforeClass(): void
    {
        self::$spec = json_decode((string) file_get_contents(__DIR__ . '/../Fixtures/openapi-v1.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, callable(ApiClient): mixed>
     */
    private function sdkCalls(): array
    {
        return [
            'GET /cl/api/v1/installation' => static fn (ApiClient $api): mixed => $api->installation(),
            'GET /cl/api/v1/company' => static fn (ApiClient $api): mixed => $api->company(),
            'GET /cl/api/v1/branches' => static fn (ApiClient $api): mixed => $api->branches(),
            'GET /cl/api/v1/services' => static fn (ApiClient $api): mixed => $api->services(),
            'GET /cl/api/v1/employees' => static fn (ApiClient $api): mixed => $api->employees(15),
            'GET /cl/api/v1/booking/dates' => static fn (ApiClient $api): mixed => $api->bookingDates(15, 3),
            'GET /cl/api/v1/booking/slots' => static fn (ApiClient $api): mixed => $api->bookingSlots(15, '2026-12-02', 3),
            'GET /cl/api/v1/appointments' => static fn (ApiClient $api): mixed => $api->appointments(new DateTimeImmutable('2026-12-01T00:00:00Z'), 1, 20),
            'GET /cl/api/v1/appointments/{appointmentId}' => static fn (ApiClient $api): mixed => $api->appointment(1),
            'POST /cl/api/v1/appointments' => static fn (ApiClient $api): mixed => $api->createAppointment(self::fullAppointment()),
            'POST /cl/api/v1/appointments/{appointmentId}/cancel' => static fn (ApiClient $api): mixed => $api->cancelAppointment(1, 'Причина'),
        ];
    }

    public function testEveryEndpointHasSdkMethod(): void
    {
        $endpoints = [];

        foreach (self::$spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $endpoints[] = strtoupper((string) $method) . ' ' . $path;
            }
        }

        $covered = array_merge(array_keys($this->sdkCalls()), ['POST /cl/api/oauth/revoke']);
        sort($endpoints);
        sort($covered);

        self::assertSame($endpoints, $covered, 'Ручки спецификации и методы SDK разошлись');
    }

    public function testSdkCallsMatchSpecAndKeepEveryResponseField(): void
    {
        foreach ($this->sdkCalls() as $endpoint => $call) {
            [$method, $pathTemplate] = explode(' ', $endpoint, 2);
            $operation = self::$spec['paths'][$pathTemplate][strtolower($method)];
            $successStatus = array_values(array_filter(array_keys($operation['responses']), static fn ($status): bool => (int) $status < 300))[0];
            $schema = $operation['responses'][$successStatus]['content']['application/json']['schema'];
            $sample = $this->sample($schema, 'root');

            $this->setUp();
            $this->storeTokens();
            $this->queueJson((int) $successStatus, $sample);

            $result = $call($this->clientik->api(self::INSTALLATION_KEY));

            $request = $this->lastRequest();
            self::assertSame($method, $request->getMethod(), $endpoint);
            $pathPattern = '#^' . preg_replace('/\\\{[^}]+\\\}/', '\d+', preg_quote($pathTemplate, '#')) . '$#';
            self::assertMatchesRegularExpression($pathPattern, $request->getUri()->getPath(), $endpoint);

            parse_str($request->getUri()->getQuery(), $query);
            $specQuery = array_column(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => $parameter['in'] === 'query'), 'name');
            self::assertSame([], array_values(array_diff(array_keys($query), $specQuery)), "{$endpoint}: параметры не из спецификации");

            self::assertEquals($sample, $this->normalize($result), "{$endpoint}: SDK теряет или искажает поля ответа");
        }
    }

    public function testNewAppointmentSendsEveryRequestField(): void
    {
        $schema = self::$spec['components']['schemas']['CreateAppAppointmentRequest'];
        $sent = array_keys(self::fullAppointment()->toArray());
        $specFields = array_keys($schema['properties']);
        sort($sent);
        sort($specFields);

        self::assertSame($specFields, $sent);
    }

    private static function fullAppointment(): NewAppointment
    {
        return new NewAppointment(15, '2026-12-02T09:00:00Z', 'Анна', '+447700900123', 'Комментарий', 3);
    }

    /**
     * Пример значения по схеме: все поля заполнены, чтобы проверить каждое.
     *
     * @param array<string, mixed> $schema
     */
    private function sample(array $schema, string $propertyName): mixed
    {
        if (isset($schema['$ref'])) {
            $schema = self::$spec['components']['schemas'][basename($schema['$ref'])];
        }

        $type = $schema['type'] ?? 'object';

        return match (true) {
            $type === 'object' => array_combine(
                array_keys($schema['properties']),
                array_map(fn (array $property, int|string $name): mixed => $this->sample($property, (string) $name), $schema['properties'], array_keys($schema['properties'])),
            ),
            $type === 'array' => [$this->sample($schema['items'], $propertyName)],
            $type === 'integer' => 7,
            $type === 'number' => 12.5,
            $type === 'boolean' => true,
            isset($schema['enum']) => $schema['enum'][0],
            ($schema['format'] ?? null) === 'date' => '2026-12-02',
            ($schema['format'] ?? null) === 'date-time', str_ends_with($propertyName, 'At') => '2026-12-02T09:00:00Z',
            default => 'текст ' . $propertyName,
        };
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            is_object($value) && method_exists($value, 'toArray') => $value->toArray(),
            is_array($value) => array_map(fn (mixed $item): mixed => $this->normalize($item), $value),
            default => $value,
        };
    }
}
