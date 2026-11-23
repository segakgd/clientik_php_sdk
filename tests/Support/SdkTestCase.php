<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Support;

use Clientik\Sdk\Clientik;
use Clientik\Sdk\ClientikConfig;
use Clientik\Sdk\Token\InMemoryTokenStorage;
use Clientik\Sdk\Token\TokenSet;
use DateTimeImmutable;
use Http\Mock\Client as MockClient;
use JsonException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

abstract class SdkTestCase extends TestCase
{
    protected const INSTALLATION_KEY = '42';

    protected MockClient $httpClient;

    protected InMemoryTokenStorage $tokenStorage;

    protected FrozenClock $clock;

    protected RecordingSleeper $sleeper;

    protected Clientik $clientik;

    protected function setUp(): void
    {
        $this->httpClient = new MockClient();
        $this->tokenStorage = new InMemoryTokenStorage();
        $this->clock = new FrozenClock();
        $this->sleeper = new RecordingSleeper();
        $factory = new Psr17Factory();
        $this->clientik = new Clientik(
            config: new ClientikConfig(
                clientId: 'app_client',
                clientSecret: 'app_secret',
                redirectUri: 'https://partner.example.com/callback',
                baseUrl: 'https://crm.example.com',
                apiBaseUrl: 'https://api.example.com',
            ),
            tokenStorage: $this->tokenStorage,
            httpClient: $this->httpClient,
            requestFactory: $factory,
            streamFactory: $factory,
            clock: $this->clock,
            sleeper: $this->sleeper,
        );
    }

    /**
     * @param array<mixed>|list<mixed>|null $body
     * @param array<string, string> $headers
     *
     * @throws JsonException
     */
    protected function queueJson(int $status, ?array $body, array $headers = []): void
    {
        $this->httpClient->addResponse(
            new Response(
                $status,
                ['Content-Type' => 'application/json'] + $headers,
                is_null($body) ? '' : json_encode($body, JSON_THROW_ON_ERROR),
            )
        );
    }

    protected function storeTokens(
        string $accessToken = 'access-1',
        string $refreshToken = 'refresh-1',
        string $expiresAt = '2026-12-01T11:00:00Z',
    ): TokenSet {
        $tokens = new TokenSet(
            $accessToken, $refreshToken, new DateTimeImmutable($expiresAt)
        );

        $this->tokenStorage->save(self::INSTALLATION_KEY, $tokens);

        return $tokens;
    }

    /**
     * @return array<string, string>
     */
    protected function formOf(RequestInterface $request): array
    {
        parse_str((string) $request->getBody(), $form);

        /** @var array<string, string> $form */
        return $form;
    }

    /**
     * @return array<mixed>
     *
     * @throws JsonException
     */
    protected function jsonOf(RequestInterface $request): array
    {
        return json_decode(
            (string) $request->getBody(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    /**
     * @return RequestInterface[]
     */
    protected function sentRequests(): array
    {
        return $this->httpClient->getRequests();
    }

    protected function lastRequest(): RequestInterface
    {
        $requests = $this->sentRequests();

        self::assertNotEmpty($requests, 'Запросов не было');

        return $requests[array_key_last($requests)];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function tokenResponse(string $accessToken = 'access-2', string $refreshToken = 'refresh-2', int $expiresIn = 3600): array
    {
        return ['token_type' => 'Bearer', 'expires_in' => $expiresIn, 'access_token' => $accessToken, 'refresh_token' => $refreshToken];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function installationResponse(int $id = 42): array
    {
        return [
            'id' => $id,
            'app' => ['id' => 5, 'name' => 'Партнёр'],
            'company' => ['id' => 7, 'name' => 'Барбершоп', 'timeZone' => 'Europe/London'],
            'scopes' => ['company.read', 'appointments.read', 'appointments.write'],
            'isTest' => false,
            'installedAt' => '2026-11-30T09:00:00Z',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function appointmentResponse(int $id = 1001, string $status = 'planned'): array
    {
        return [
            'id' => $id,
            'status' => $status,
            'scheduledAt' => '2026-12-02T09:00:00Z',
            'scheduledEndAt' => '2026-12-02T10:00:00Z',
            'service' => ['id' => 15, 'title' => 'Стрижка'],
            'employee' => ['id' => 3, 'name' => 'Иван'],
            'updatedAt' => '2026-12-01T10:00:00Z',
            'createdAt' => '2026-12-01T10:00:00Z',
        ];
    }

    protected static function emptyResponse(int $status): ResponseInterface
    {
        return new Response($status);
    }
}
