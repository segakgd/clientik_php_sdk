<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Unit\Webhook;

use Clientik\Sdk\Exception\InvalidWebhookSignatureException;
use Clientik\Sdk\Model\AppointmentStatus;
use Clientik\Sdk\Tests\Support\FrozenClock;
use Clientik\Sdk\Webhook\WebhookEventType;
use Clientik\Sdk\Webhook\WebhookVerifier;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class WebhookVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test';

    private FrozenClock $clock;

    private WebhookVerifier $verifier;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock('2026-12-01T10:00:00Z');
        $this->verifier = new WebhookVerifier(self::SECRET, $this->clock);
    }

    public function testValidAppointmentEvent(): void
    {
        $body = $this->body('appointment.cancelled', ['id' => 1001, 'status' => 'cancelled', 'scheduledAt' => '2026-12-02T09:00:00Z']);

        $event = $this->verifier->verify($body, $this->sign($body, $this->clock->now()->getTimestamp()));

        self::assertSame('5f0c1c9e-8a51-4d3c-9d7e-1b2f3a4c5d6e', $event->id);
        self::assertSame(WebhookEventType::APPOINTMENT_CANCELLED, $event->type);
        self::assertSame(42, $event->installationId);
        self::assertSame(7, $event->companyId);
        self::assertSame('2026-12-01T09:59:58+00:00', $event->createdAt->format(DATE_ATOM));
        self::assertSame(AppointmentStatus::Cancelled, $event->appointment()?->status);
        self::assertTrue($event->isAppointmentEvent());
    }

    public function testInstallationAndPingEventsHaveNoAppointment(): void
    {
        $body = $this->body('installation.uninstalled', ['companyId' => 7]);

        $event = $this->verifier->verify($body, $this->sign($body, $this->clock->now()->getTimestamp()));

        self::assertNull($event->appointment());
        self::assertSame(['companyId' => 7], $event->data);

        $ping = json_encode(['id' => 'p', 'type' => 'ping', 'createdAt' => '2026-12-01T10:00:00+00:00', 'installationId' => null, 'companyId' => null, 'data' => ['appId' => 5]], JSON_THROW_ON_ERROR);
        $pingEvent = $this->verifier->verify($ping, $this->sign($ping, $this->clock->now()->getTimestamp()));

        self::assertNull($pingEvent->installationId);
        self::assertSame(WebhookEventType::PING, $pingEvent->type);
    }

    public function testVerifiesPsr7Request(): void
    {
        $body = $this->body('appointment.created', ['id' => 1, 'status' => 'planned']);
        $request = new ServerRequest('POST', '/hooks', ['X-Clientik-Signature' => $this->sign($body, $this->clock->now()->getTimestamp())], $body);

        self::assertSame(1, $this->verifier->verifyRequest($request)->appointment()?->id);
    }

    /**
     * @return iterable<string, array{callable(string, int): string}>
     */
    public static function forgedSignatures(): iterable
    {
        yield 'чужой секрет' => [static fn(string $body, int $time): string => 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $body, 'other')];
        yield 'подменено время' => [static fn(string $body, int $time): string => 't=' . ($time + 1) . ',v1=' . hash_hmac('sha256', $time . '.' . $body, self::SECRET)];
        yield 'старая подпись' => [static fn(string $body, int $time): string => 't=' . ($time - 301) . ',v1=' . hash_hmac('sha256', ($time - 301) . '.' . $body, self::SECRET)];
        yield 'из будущего' => [static fn(string $body, int $time): string => 't=' . ($time + 301) . ',v1=' . hash_hmac('sha256', ($time + 301) . '.' . $body, self::SECRET)];
        yield 'без v1' => [static fn(string $body, int $time): string => 't=' . $time];
        yield 'мусор' => [static fn(string $body, int $time): string => 'garbage'];
        yield 'пусто' => [static fn(string $body, int $time): string => ''];
    }

    /**
     * @param callable(string, int): string $signature
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('forgedSignatures')]
    public function testForgedSignatureIsRejected(callable $signature): void
    {
        $body = $this->body('appointment.created', ['id' => 1, 'status' => 'planned']);

        $this->expectException(InvalidWebhookSignatureException::class);

        $this->verifier->verify($body, $signature($body, $this->clock->now()->getTimestamp()));
    }

    public function testTamperedBodyIsRejected(): void
    {
        $body = $this->body('appointment.created', ['id' => 1, 'status' => 'planned']);
        $signature = $this->sign($body, $this->clock->now()->getTimestamp());

        $this->expectException(InvalidWebhookSignatureException::class);

        $this->verifier->verify(str_replace('"id":1', '"id":2', $body), $signature);
    }

    public function testAnyOfSeveralSignaturesMayMatch(): void
    {
        // Задел на плавную смену секрета: в заголовке может прийти несколько v1.
        $body = $this->body('appointment.created', ['id' => 1, 'status' => 'planned']);
        $time = $this->clock->now()->getTimestamp();
        $header = 't=' . $time . ',v1=' . hash_hmac('sha256', $time . '.' . $body, 'old') . ',v1=' . hash_hmac('sha256', $time . '.' . $body, self::SECRET);

        self::assertSame(1, $this->verifier->verify($body, $header)->appointment()?->id);
    }

    public function testInvalidJsonIsRejectedAfterValidSignature(): void
    {
        $this->expectException(InvalidWebhookSignatureException::class);
        $this->expectExceptionMessage('Тело вебхука — не JSON события');

        $this->verifier->verify('not json', $this->sign('not json', $this->clock->now()->getTimestamp()));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function body(string $type, array $data): string
    {
        return json_encode([
            'id' => '5f0c1c9e-8a51-4d3c-9d7e-1b2f3a4c5d6e',
            'type' => $type,
            'createdAt' => '2026-12-01T09:59:58+00:00',
            'installationId' => 42,
            'companyId' => 7,
            'data' => $data,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function sign(string $body, int $timestamp): string
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, self::SECRET);
    }
}
