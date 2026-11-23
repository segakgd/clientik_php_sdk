<?php

declare(strict_types=1);

namespace Clientik\Sdk\Webhook;

use Clientik\Sdk\Exception\InvalidWebhookSignatureException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\RequestInterface;
use SensitiveParameter;
use Throwable;

/**
 * Проверка вебхука: X-Clientik-Signature: t={unix-время},v1={hex(HMAC-SHA256(секрет, "{t}.{тело}"))}.
 * Подпись старше (или новее) `$toleranceSeconds` отклоняется — перехваченный запрос нельзя повторить.
 */
final class WebhookVerifier
{
    public const SIGNATURE_HEADER = 'X-Clientik-Signature';

    public function __construct(
        #[SensitiveParameter]
        private readonly string $secret,
        private readonly ClockInterface $clock,
        private readonly int $toleranceSeconds = 300,
    ) {}

    /**
     * @param string $rawBody тело запроса как есть, до разбора JSON (php://input)
     *
     * @throws InvalidWebhookSignatureException
     */
    public function verify(string $rawBody, string $signatureHeader): WebhookEvent
    {
        [$timestamp, $signatures] = self::parseHeader($signatureHeader);

        if (is_null($timestamp) || $signatures === []) {
            throw new InvalidWebhookSignatureException('Нет подписи вебхука или она в неверном формате');
        }

        if (abs($this->clock->now()->getTimestamp() - $timestamp) > $this->toleranceSeconds) {
            throw new InvalidWebhookSignatureException('Подпись вебхука устарела');
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->secret);
        $isValid = false;

        foreach ($signatures as $signature) {
            $isValid = hash_equals($expected, $signature) || $isValid;
        }

        if (!$isValid) {
            throw new InvalidWebhookSignatureException('Подпись вебхука не совпадает');
        }

        try {
            $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);

            if (!is_array($payload) || !isset($payload['id'], $payload['type'], $payload['createdAt'])) {
                throw new InvalidWebhookSignatureException('Тело вебхука — не JSON события');
            }

            return WebhookEvent::fromArray($payload);
        } catch (InvalidWebhookSignatureException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new InvalidWebhookSignatureException('Тело вебхука — не JSON события', 0, $exception);
        }
    }

    /**
     * @throws InvalidWebhookSignatureException
     */
    public function verifyRequest(RequestInterface $request): WebhookEvent
    {
        $body = (string) $request->getBody();
        $request->getBody()->rewind();

        return $this->verify($body, $request->getHeaderLine(self::SIGNATURE_HEADER));
    }

    /**
     * @return array{?int, string[]}
     */
    private static function parseHeader(string $header): array
    {
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($name === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($name === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        return [$timestamp, $signatures];
    }
}
