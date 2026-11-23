<?php

declare(strict_types=1);

namespace Clientik\Sdk\OAuth;

use SensitiveParameter;

/**
 * Начатое подключение: адрес экрана согласия и секреты, которые нужно сохранить в сессии пользователя до возврата
 * на redirect URI (`toArray()` / `fromArray()`).
 */
final readonly class AuthorizationRequest
{
    public function __construct(
        public string $url,
        public string $state,
        #[SensitiveParameter]
        public string $codeVerifier,
    ) {}

    /**
     * @return array{url: string, state: string, codeVerifier: string}
     */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'state' => $this->state,
            'codeVerifier' => $this->codeVerifier,
        ];
    }

    /**
     * @param array{url: string, state: string, codeVerifier: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['url'],
            $data['state'],
            $data['codeVerifier'],
        );
    }
}
