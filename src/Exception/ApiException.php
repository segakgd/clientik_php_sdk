<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

use Throwable;

/**
 * Ошибка API: `{message, key}`. Опирайтесь на `$errorKey`, текст сообщения может меняться.
 */
class ApiException extends ClientikException
{
    /**
     * @param array<mixed> $body разобранное тело ответа
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly string $errorKey,
        public readonly array $body = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
