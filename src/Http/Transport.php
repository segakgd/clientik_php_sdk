<?php

declare(strict_types=1);

namespace Clientik\Sdk\Http;

use Clientik\Sdk\Clientik;
use Clientik\Sdk\ClientikConfig;
use Clientik\Sdk\Exception\TransportException;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Отправка запросов с повторами.
 *
 * - 429 повторяется всегда (запрос не выполнялся), с паузой из Retry-After; дольше maxRetryAfterSeconds не ждём.
 * - 5xx, обрыв сети и 409 idempotency_key_in_progress — только для повторяемых запросов, с паузой 1, 2, 4… с.
 *   Неповторяемые — выдача токенов: код и refresh-токен одноразовые, повтор после потерянного ответа их сожжёт.
 *
 * @internal
 */
final class Transport
{
    private const RETRYABLE_STATUSES = [
        500,
        502,
        503,
        504,
    ];

    private const MAX_BACKOFF_SECONDS = 30;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly ClientikConfig $config,
        private readonly Sleeper $sleeper,
    ) {}

    /**
     * @param array<string, string> $headers
     *
     * @throws TransportException
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        bool $isRetryable = true,
    ): ResponseInterface {
        $attempt = 0;

        while (true) {
            $request = $this->requestFactory->createRequest($method, $url)
                ->withHeader('User-Agent', 'clientik-php-sdk/' . Clientik::VERSION)
                ->withHeader('Accept', 'application/json');

            foreach ($headers as $name => $value) {
                $request = $request->withHeader($name, $value);
            }

            if (!is_null($body)) {
                $request = $request->withBody($this->streamFactory->createStream($body));
            }

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                if (!$isRetryable || $attempt >= $this->config->maxRetries) {
                    throw new TransportException(
                        "Клиентик недоступен: {$exception->getMessage()}",
                        0,
                        $exception,
                    );
                }

                $this->sleeper->sleep($this->backoff($attempt++));

                continue;
            }

            $delay = $this->retryDelay(
                response: $response,
                isRetryable: $isRetryable,
                attempt: $attempt,
            );

            if (is_null($delay) || $attempt >= $this->config->maxRetries) {
                return $response;
            }

            $this->sleeper->sleep($delay);
            ++$attempt;
        }
    }

    /**
     * Через сколько секунд повторить или null — отдать ответ как есть.
     */
    private function retryDelay(ResponseInterface $response, bool $isRetryable, int $attempt): ?int
    {
        $status = $response->getStatusCode();

        if ($status === 429) {
            $retryAfter = self::retryAfter($response);

            return $retryAfter > $this->config->maxRetryAfterSeconds ? null : max(1, $retryAfter);
        }

        if (!$isRetryable) {
            return null;
        }

        $isInProgress = $status === 409 && (Json::decode($response)['key'] ?? null) === 'idempotency_key_in_progress';

        return in_array($status, self::RETRYABLE_STATUSES, true) || $isInProgress
            ? $this->backoff($attempt)
            : null;
    }

    public static function retryAfter(ResponseInterface $response): int
    {
        $header = trim($response->getHeaderLine('Retry-After'));

        if (ctype_digit($header)) {
            return (int) $header;
        }

        $date = $header === ''
            ? false
            : DateTimeImmutable::createFromFormat(DATE_RFC7231, $header);

        return $date === false
            ? 1
            : max(1, $date->getTimestamp() - time());
    }

    private function backoff(int $attempt): int
    {
        return min(2 ** $attempt, self::MAX_BACKOFF_SECONDS);
    }
}
