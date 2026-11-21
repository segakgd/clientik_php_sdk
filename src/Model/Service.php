<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

/**
 * Услуга, доступная для онлайн-записи.
 */
final class Service
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly ?string $description,
        public readonly ?int $durationMinutes,
        public readonly ?float $price,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            title: (string) $data['title'],
            description: isset($data['description'])
                ? (string) $data['description']
                : null,
            durationMinutes: isset($data['durationMinutes'])
                ? (int) $data['durationMinutes']
                : null,
            price: isset($data['price'])
                ? (float) $data['price']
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
            'title' => $this->title,
            'description' => $this->description,
            'durationMinutes' => $this->durationMinutes,
            'price' => $this->price,
        ];
    }
}
