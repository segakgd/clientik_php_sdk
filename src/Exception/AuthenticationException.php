<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 401 или нет действующих токенов подключения.
 *
 * Ключи: invalid_token, installation_revoked, app_blocked, app_unavailable, company_unavailable, invalid_grant
 * (refresh-токен отозван), tokens_not_found (в хранилище нет токенов).
 */
final class AuthenticationException extends ApiException
{
    private const RECONNECT_KEYS = [
        'invalid_token',
        'installation_revoked',
        'invalid_grant',
        'tokens_not_found',
    ];

    /**
     * Нужно ли заново провести владельца через экран согласия. Для блокировки, снятия с публикации и архивной
     * компании — нет: доступ вернётся сам или не вернётся вовсе.
     */
    public function requiresReconnect(): bool
    {
        return in_array($this->errorKey, self::RECONNECT_KEYS, true);
    }
}
