<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;

/**
 * Новая запись клиента.
 */
final readonly class NewAppointment
{
    public DateTimeImmutable $scheduledAt;

    /**
     * @param DateTimeInterface|string $scheduledAt время из bookingSlots() — объект или строка ISO 8601
     * @param int|null $employeeId мастер из employees(); null — по настройкам онлайн-записи компании
     *
     * @throws Exception
     */
    public function __construct(
        public int $serviceId,
        DateTimeInterface|string $scheduledAt,
        public string $clientName,
        public string $clientPhone,
        public ?string $comment = null,
        public ?int $employeeId = null,
    ) {
        $this->scheduledAt = is_string($scheduledAt)
            ? new DateTimeImmutable($scheduledAt)
            : DateTimeImmutable::createFromInterface($scheduledAt);
    }

    /**
     * Тело запроса: необязательные поля без значения не отправляются.
     *
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'serviceId' => $this->serviceId,
            'scheduledAt' => (string) DateFormat::format($this->scheduledAt),
            'clientName' => $this->clientName,
            'clientPhone' => $this->clientPhone,
            'comment' => $this->comment,
            'employeeId' => $this->employeeId,
        ], static fn (int|string|null $value): bool => !is_null($value));
    }
}
