<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

/**
 * 422 — неверные поля запроса (validation_failed) или повтор Idempotency-Key с другим телом (idempotency_key_reused).
 */
final class ValidationException extends ApiException
{
    /**
     * @return array<string, string> поле => сообщение
     */
    public function fieldErrors(): array
    {
        $errors = [];

        foreach ($this->body['errors'] ?? [] as $error) {
            if (is_array($error) && isset($error['field'], $error['message'])) {
                $errors[(string) $error['field']] = (string) $error['message'];
            }
        }

        return $errors;
    }
}
