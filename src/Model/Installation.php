<?php

declare(strict_types=1);

namespace Clientik\Sdk\Model;

use DateTimeImmutable;
use Exception;

/**
 * Подключение, к которому относится токен: приложение, компания и действующие права.
 */
final class Installation
{
    /**
     * @param string[] $scopes
     */
    public function __construct(
        public readonly int $id,
        public readonly int $appId,
        public readonly string $appName,
        public readonly int $companyId,
        public readonly string $companyName,
        public readonly string $companyTimeZone,
        public readonly array $scopes,
        public readonly bool $isTest,
        public readonly ?DateTimeImmutable $installedAt,
    ) {}

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws Exception
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            appId: (int) ($data['app']['id'] ?? 0),
            appName: (string) ($data['app']['name'] ?? ''),
            companyId: (int) ($data['company']['id'] ?? 0),
            companyName: (string) ($data['company']['name'] ?? ''),
            companyTimeZone: (string) ($data['company']['timeZone'] ?? 'UTC'),
            scopes: array_values(array_map('strval', $data['scopes'] ?? [])),
            isTest: (bool) ($data['isTest'] ?? false),
            installedAt: DateFormat::parse($data['installedAt'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'app' => [
                'id' => $this->appId,
                'name' => $this->appName,
            ],
            'company' => [
                'id' => $this->companyId,
                'name' => $this->companyName,
                'timeZone' => $this->companyTimeZone,
            ],
            'scopes' => $this->scopes,
            'isTest' => $this->isTest,
            'installedAt' => DateFormat::format($this->installedAt),
        ];
    }
}
