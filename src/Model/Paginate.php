<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

final readonly class Paginate
{
    public function __construct(
        public int $currentPage,
        public int $lastPage,
        public ?int $nextPage,
        public ?int $prevPage,
        public int $totalItems,
        public int $totalPages,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            currentPage: (int) ($data['currentPage'] ?? 1),
            lastPage: (int) ($data['lastPage'] ?? 1),
            nextPage: isset($data['nextPage'])
                ? (int) $data['nextPage']
                : null,
            prevPage: isset($data['prevPage'])
                ? (int) $data['prevPage']
                : null,
            totalItems: (int) ($data['totalItems'] ?? 0),
            totalPages: (int) ($data['totalPages'] ?? 1),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currentPage' => $this->currentPage,
            'lastPage' => $this->lastPage,
            'nextPage' => $this->nextPage,
            'prevPage' => $this->prevPage,
            'totalItems' => $this->totalItems,
            'totalPages' => $this->totalPages,
        ];
    }
}
