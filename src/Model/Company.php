<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

final class Company
{
    /**
     * @param string $timeZone часовой пояс компании (IANA) — в нём даты из bookingDates()
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $timeZone,
        public readonly ?string $address,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            timeZone: (string) $data['timeZone'],
            address: isset($data['address'])
                ? (string) $data['address']
                : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'timeZone' => $this->timeZone,
            'address' => $this->address,
        ];
    }
}
