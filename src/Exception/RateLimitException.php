<?php

declare(strict_types=1);

namespace Clientik\Sdk\Exception;

use Throwable;

/**
 * 429 — лимит запросов исчерпан. `$retryAfter` — через сколько секунд можно повторить.
 */
final class RateLimitException extends ApiException
{
    /**
     * @param array<mixed> $body
     */
    public function __construct(
        string $message,
        int $statusCode,
        string $errorKey,
        array $body,
        public readonly int $retryAfter,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $errorKey, $body, $previous);
    }
}
