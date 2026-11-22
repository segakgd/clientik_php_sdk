<?php

declare(strict_types=1);

namespace Clientik\Sdk;

use SensitiveParameter;

/**
 * Настройки приложения: client_id и секрет из раздела «Для разработчиков», redirect URI из карточки приложения.
 */
final readonly class ClientikConfig
{
    public string $baseUrl;

    public string $apiBaseUrl;

    /**
     * @param string $baseUrl адрес Клиентика — на нём экран согласия
     * @param string|null $apiBaseUrl адрес API и выдачи токенов, если отличается от $baseUrl
     * @param int $maxRetries сколько раз повторять запрос при 429, 5xx и обрыве сети
     * @param int $maxRetryAfterSeconds дольше этого при 429 не ждать — сразу RateLimitException
     */
    public function __construct(
        public string $clientId,
        #[SensitiveParameter]
        public string $clientSecret,
        public string $redirectUri,
        string $baseUrl = 'https://clientik.ru',
        ?string $apiBaseUrl = null,
        public int $maxRetries = 3,
        public int $maxRetryAfterSeconds = 60,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiBaseUrl = rtrim($apiBaseUrl ?? $baseUrl, '/');
    }
}
