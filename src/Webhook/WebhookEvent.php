<?php

declare(strict_types=1);

namespace Clientik\Sdk\Webhook;

use Clientik\Sdk\Model\Appointment;
use DateTimeImmutable;
use Exception;

/**
 * Событие вебхука. `$id` одинаков у всех повторов доставки — по нему отсекайте уже обработанные события.
 * Порядок доставки не гарантирован: сравнивайте updatedAt записи.
 */
final readonly class WebhookEvent
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $id,
        public string $type,
        public DateTimeImmutable $createdAt,
        public ?int $installationId,
        public ?int $companyId,
        public array $data,
    ) {}

    public function isAppointmentEvent(): bool
    {
        return str_starts_with($this->type, 'appointment.');
    }

    /**
     * Ключ подключения для Clientik::api() и хранилища токенов; null — у ping.
     */
    public function installationKey(): ?string
    {
        return is_null($this->installationId)
            ? null
            : (string) $this->installationId;
    }

    /**
     * Запись из события appointment.*; для остальных событий — null.
     *
     * @throws Exception
     */
    public function appointment(): ?Appointment
    {
        return $this->isAppointmentEvent() && isset($this->data['id'], $this->data['status'])
            ? Appointment::fromArray($this->data)
            : null;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws Exception
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) $payload['id'],
            type: (string) $payload['type'],
            createdAt: new DateTimeImmutable((string) $payload['createdAt']),
            installationId: isset($payload['installationId']) ? (int) $payload['installationId'] : null,
            companyId: isset($payload['companyId']) ? (int) $payload['companyId'] : null,
            data: is_array($payload['data'] ?? null) ? $payload['data'] : [],
        );
    }
}
