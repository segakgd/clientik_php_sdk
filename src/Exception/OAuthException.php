<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

use Throwable;

/**
 * Ошибка OAuth: выдачи токенов (`/cl/api/oauth/token`) или возврата с экрана согласия.
 * `$error` — код по RFC 6749: invalid_grant, invalid_client, invalid_request, access_denied и т. п.
 */
class OAuthException extends ClientikException
{
    public function __construct(
        string $message,
        public readonly string $error,
        public readonly int $statusCode = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
