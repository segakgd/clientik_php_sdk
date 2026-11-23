<?php

declare(strict_types=1);

namespace Clientik\Sdk\Http;

use Clientik\Sdk\Exception\ApiException;
use Clientik\Sdk\Exception\AuthenticationException;
use Clientik\Sdk\Exception\BadRequestException;
use Clientik\Sdk\Exception\ConflictException;
use Clientik\Sdk\Exception\InsufficientScopeException;
use Clientik\Sdk\Exception\NotFoundException;
use Clientik\Sdk\Exception\RateLimitException;
use Clientik\Sdk\Exception\ServerException;
use Clientik\Sdk\Exception\ValidationException;
use Psr\Http\Message\ResponseInterface;

/**
 * Ответ с ошибкой API `{message, key}` → типизированное исключение.
 *
 * @internal
 */
final class ErrorMapper
{
    private const DEFAULT_KEYS = [
        400 => 'bad_request',
        401 => 'unauthorized',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        422 => 'validation_failed',
        429 => 'rate_limit_exceeded',
    ];

    public static function fromResponse(ResponseInterface $response): ApiException
    {
        $status = $response->getStatusCode();
        $body = Json::decode($response);

        $key = is_string($body['key'] ?? null)
            ? $body['key']
            : (self::DEFAULT_KEYS[$status] ?? ($status >= 500 ? 'server_error' : 'http_' . $status));

        $message = is_string($body['message'] ?? null)
            ? $body['message']
            : "Клиентик ответил HTTP {$status}";

        return match (true) {
            $status === 400 => new BadRequestException($message, $status, $key, $body),
            $status === 401 => new AuthenticationException($message, $status, $key, $body),
            $status === 403 => new InsufficientScopeException($message, $status, $key, $body),
            $status === 404 => new NotFoundException($message, $status, $key, $body),
            $status === 409 => new ConflictException($message, $status, $key, $body),
            $status === 422 => new ValidationException($message, $status, $key, $body),
            $status === 429 => new RateLimitException($message, $status, $key, $body, Transport::retryAfter($response)),
            $status >= 500 => new ServerException($message, $status, $key, $body),
            default => new ApiException($message, $status, $key, $body),
        };
    }
}
