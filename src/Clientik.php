<?php

declare(strict_types=1);

namespace Clientik\Sdk;

use Clientik\Sdk\Http\RealSleeper;
use Clientik\Sdk\Http\Sleeper;
use Clientik\Sdk\Http\Transport;
use Clientik\Sdk\OAuth\OAuthClient;
use Clientik\Sdk\Token\TokenStorage;
use Clientik\Sdk\Webhook\WebhookVerifier;
use DateTimeImmutable;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;

/**
 * Точка входа SDK.
 *
 * ```php
 * $clientik = new Clientik(new ClientikConfig($clientId, $clientSecret, $redirectUri), new FileTokenStorage($dir));
 * $request = $clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ]);  // → экран согласия
 * $connection = $clientik->oauth()->handleCallback($_GET, $request);                  // ← возврат
 * $clientik->api($connection->installationKey)->services();
 * ```
 *
 * HTTP-клиент (PSR-18) и фабрики (PSR-17) находятся автоматически среди установленных пакетов (Guzzle,
 * Symfony HttpClient и т. п.) или передаются явно.
 */
final class Clientik
{
    public const VERSION = '0.1.0';

    private readonly Transport $transport;

    private readonly OAuthClient $oauthClient;

    private readonly ClockInterface $clock;

    private readonly Sleeper $sleeper;

    public function __construct(
        private readonly ClientikConfig $config,
        private readonly TokenStorage $tokenStorage,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?ClockInterface $clock = null,
        ?Sleeper $sleeper = null,
    ) {
        $this->clock = $clock ?? new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable();
            }
        };

        $this->sleeper = $sleeper ?? new RealSleeper();

        $this->transport = new Transport(
            httpClient: $httpClient ?? Psr18ClientDiscovery::find(),
            requestFactory: $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            streamFactory: $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
            config: $config,
            sleeper: $this->sleeper,
        );

        $this->oauthClient = new OAuthClient(
            config: $config,
            transport: $this->transport,
            tokenStorage: $tokenStorage,
            clock: $this->clock,
        );
    }

    public function oauth(): OAuthClient
    {
        return $this->oauthClient;
    }

    /**
     * API от имени подключения. `$installationKey` — Connection::$installationKey (id подключения строкой).
     */
    public function api(string $installationKey): ApiClient
    {
        return new ApiClient(
            installationKey: $installationKey,
            config: $this->config,
            transport: $this->transport,
            oauthClient: $this->oauthClient,
            tokenStorage: $this->tokenStorage,
            clock: $this->clock,
            sleeper: $this->sleeper,
        );
    }

    /**
     * Проверка вебхуков. Секрет — из раздела «Для разработчиков» (whsec_…), это не client_secret.
     */
    public function webhooks(#[SensitiveParameter] string $webhookSecret): WebhookVerifier
    {
        return new WebhookVerifier(
            secret: $webhookSecret,
            clock: $this->clock,
        );
    }
}
