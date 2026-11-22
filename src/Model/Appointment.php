<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

use DateTimeImmutable;
use Exception;

/**
 * Запись, созданная вашим приложением.
 *
 * `$status` — null, если API вернул статус, которого эта версия SDK не знает (в v1 новые значения перечислений
 * не считаются ломающим изменением); исходное значение — в `$rawStatus`.
 */
final class Appointment
{
    public function __construct(
        public readonly int $id,
        public readonly ?AppointmentStatus $status,
        public readonly string $rawStatus,
        public readonly ?DateTimeImmutable $scheduledAt,
        public readonly ?DateTimeImmutable $scheduledEndAt,
        public readonly ?int $serviceId,
        public readonly ?string $serviceTitle,
        public readonly ?int $employeeId,
        public readonly ?string $employeeName,
        public readonly ?DateTimeImmutable $updatedAt,
        public readonly ?DateTimeImmutable $createdAt,
    ) {}

    public function isCancelled(): bool
    {
        return $this->status === AppointmentStatus::Cancelled;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws Exception
     */
    public static function fromArray(array $data): self
    {
        $service = is_array($data['service'] ?? null)
            ? $data['service']
            : null;

        $employee = is_array($data['employee'] ?? null)
            ? $data['employee']
            : null;

        return new self(
            id: (int) $data['id'],
            status: AppointmentStatus::tryFrom((string) $data['status']),
            rawStatus: (string) $data['status'],
            scheduledAt: DateFormat::parse($data['scheduledAt'] ?? null),
            scheduledEndAt: DateFormat::parse($data['scheduledEndAt'] ?? null),
            serviceId: isset($service['id'])
                ? (int) $service['id']
                : null,
            serviceTitle: isset($service['title'])
                ? (string) $service['title']
                : null,
            employeeId: isset($employee['id'])
                ? (int) $employee['id']
                : null,
            employeeName: isset($employee['name'])
                ? (string) $employee['name']
                : null,
            updatedAt: DateFormat::parse($data['updatedAt'] ?? null),
            createdAt: DateFormat::parse($data['createdAt'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->rawStatus,
            'scheduledAt' => DateFormat::format($this->scheduledAt),
            'scheduledEndAt' => DateFormat::format($this->scheduledEndAt),
            'service' => is_null($this->serviceTitle)
                ? null
                : [
                    'id' => $this->serviceId,
                    'title' => $this->serviceTitle
                ],
            'employee' => is_null($this->employeeName)
                ? null
                : [
                    'id' => $this->employeeId,
                    'name' => $this->employeeName
                ],
            'updatedAt' => DateFormat::format($this->updatedAt),
            'createdAt' => DateFormat::format($this->createdAt),
        ];
    }
}
