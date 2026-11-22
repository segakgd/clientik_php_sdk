<?php

declare(strict_types=1);

namespace Clientik\Sdk\Token;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use SensitiveParameter;

/**
 * Пара токенов подключения. Access-токен живёт час, refresh-токен — 90 дней и одноразовый: после обновления
 * действует только новый, поэтому сохраняйте каждую новую пару.
 */
final readonly class TokenSet
{
    public function __construct(
        #[SensitiveParameter]
        public string $accessToken,
        #[SensitiveParameter]
        public string $refreshToken,
        public DateTimeImmutable $expiresAt,
    ) {}

    public function expiresWithin(DateTimeInterface $now, int $seconds): bool
    {
        return $this->expiresAt->getTimestamp() - $now->getTimestamp() <= $seconds;
    }

    /**
     * @return array{accessToken: string, refreshToken: string, expiresAt: string}
     */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'refreshToken' => $this->refreshToken,
            'expiresAt' => $this->expiresAt->format(DATE_ATOM),
        ];
    }

    /**
     * @param array{accessToken: string, refreshToken: string, expiresAt: string} $data
     *
     * @throws Exception
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accessToken: $data['accessToken'],
            refreshToken: $data['refreshToken'],
            expiresAt: new DateTimeImmutable($data['expiresAt']),
        );
    }
}
