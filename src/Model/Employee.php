<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

/**
 * Мастер, которого клиент может выбрать для услуги.
 */
final class Employee
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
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
        ];
    }
}
