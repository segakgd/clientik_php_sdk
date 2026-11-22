<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

use Exception;

final class AppointmentPage
{
    /**
     * @param Appointment[] $items
     */
    public function __construct(
        public readonly array $items,
        public readonly Paginate $paginate,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @throws Exception
     */
    public static function fromArray(array $data): self
    {
        return new self(
            items: array_map(
                static fn (array $item): Appointment => Appointment::fromArray($item),
                    $data['items'] ?? [],
            ),
            paginate: Paginate::fromArray(
                $data['paginate'] ?? [],
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'items' => array_map(
                static fn (Appointment $item): array => $item->toArray(),
                $this->items,
            ),
            'paginate' => $this->paginate->toArray(),
        ];
    }
}
