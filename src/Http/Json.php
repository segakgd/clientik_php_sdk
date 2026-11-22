<?php

declare(strict_types=1);

namespace Clientik\Sdk\Http;

use JsonException;
use Psr\Http\Message\ResponseInterface;

/**
 * @internal
 */
final class Json
{
    /**
     * Тело ответа как массив; не JSON — пустой массив.
     *
     * @return array<mixed>
     */
    public static function decode(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $response->getBody()->rewind();

        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<mixed>|object $data
     *
     * @throws JsonException
     */
    public static function encode(array|object $data): string
    {
        return json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }
}
