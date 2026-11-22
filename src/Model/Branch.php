<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

/**
 * Филиал (объект) компании.
 */
final class Branch
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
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
            'address' => $this->address,
        ];
    }
}
