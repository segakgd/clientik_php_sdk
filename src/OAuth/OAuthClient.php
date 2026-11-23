<?php

declare(strict_types=1);

namespace Clientik\Sdk\OAuth;

use Clientik\Sdk\ClientikConfig;
use Clientik\Sdk\Exception\AccessDeniedException;
use Clientik\Sdk\Exception\ApiException;
use Clientik\Sdk\Exception\InvalidStateException;
use Clientik\Sdk\Exception\OAuthException;
use Clientik\Sdk\Exception\TransportException;
use Clientik\Sdk\Http\ErrorMapper;
use Clientik\Sdk\Http\Json;
use Clientik\Sdk\Http\Transport;
use Clientik\Sdk\Model\Installation;
use Clientik\Sdk\Token\TokenSet;
use Clientik\Sdk\Token\TokenStorage;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Random\RandomException;
use SensitiveParameter;

/**
 * OAuth 2.0 Authorization Code + PKCE: экран согласия, обмен кода, обновление и отзыв токенов.
 */
final readonly class OAuthClient
{
    public function __construct(
        private ClientikConfig $config,
        private Transport $transport,
        private TokenStorage $tokenStorage,
        private ClockInterface $clock,
    ) {}

    /**
     * Начать подключение: перенаправьте владельца компании на `$request->url`, а сам `$request` сохраните в
     * сессии — он нужен в handleCallback().
     *
     * @param string[] $scopes права из Scope::*
     * @throws RandomException
     */
    public function createAuthorizationRequest(array $scopes, ?string $state = null): AuthorizationRequest
    {
        $state ??= bin2hex(random_bytes(16));
        $codeVerifier = Pkce::verifier();
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $this->config->clientId,
            'redirect_uri' => $this->config->redirectUri,
            'scope' => implode(' ', $scopes),
            'state' => $state,
            'code_challenge' => Pkce::challenge($codeVerifier),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return new AuthorizationRequest(
            $this->config->baseUrl . '/cl/oauth/authorize?' . $query,
            $state,
            $codeVerifier
        );
    }

    /**
     * Возврат на redirect URI: проверяет state, меняет код на токены, узнаёт подключение и сохраняет токены
     * в хранилище под его id.
     *
     * @param array<string, mixed> $query параметры адреса возврата ($_GET)
     *
     * @throws InvalidStateException  state не совпал — не обрабатывайте такой запрос
     * @throws AccessDeniedException  владелец отказал
     * @throws OAuthException
     */
    public function handleCallback(array $query, AuthorizationRequest $request): Connection
    {
        $state = $query['state'] ?? null;

        if (!is_string($state) || !hash_equals($request->state, $state)) {
            throw new InvalidStateException(
                'state не совпадает с отправленным — запрос не от вашего подключения',
                'invalid_state'
            );
        }

        $error = $query['error'] ?? null;

        if ($error === 'access_denied') {
            throw new AccessDeniedException(
                'Владелец компании отказал в доступе',
                'access_denied'
            );
        }

        if (is_string($error)) {
            $errorDescription = is_string($query['error_description'] ?? null)
                ? $query['error_description']
                : $error;

            throw new OAuthException(
                $errorDescription,
                $error
            );
        }

        $code = $query['code'] ?? null;

        if (!is_string($code) || $code === '') {
            throw new OAuthException('В адресе возврата нет кода авторизации', 'invalid_request');
        }

        $tokens = $this->exchangeCode($code, $request->codeVerifier);
        $installation = $this->fetchInstallation($tokens);
        $installationKey = (string) $installation->id;
        $this->tokenStorage->save($installationKey, $tokens);

        return new Connection(
            $installationKey,
            $installation,
            $tokens,
        );
    }

    /**
     * @throws OAuthException
     */
    public function exchangeCode(string $code, #[SensitiveParameter] string $codeVerifier): TokenSet
    {
        return $this->requestTokens([
            'grant_type' => 'authorization_code',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'redirect_uri' => $this->config->redirectUri,
            'code' => $code,
            'code_verifier' => $codeVerifier,
        ]);
    }

    /**
     * Новая пара токенов. Прежний refresh-токен после этого не действует — сохраните новую пару.
     * Обычно вызывать не нужно: ApiClient обновляет токены сам.
     *
     * @throws OAuthException
     */
    public function refresh(#[SensitiveParameter] string $refreshToken): TokenSet
    {
        return $this->requestTokens([
            'grant_type' => 'refresh_token',
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * Отозвать токен (RFC 7009). Отзыв refresh-токена отзывает и выданный с ним access-токен.
     *
     * @param 'access_token'|'refresh_token'|null $tokenTypeHint
     *
     * @throws OAuthException
     */
    public function revoke(#[SensitiveParameter] string $token, ?string $tokenTypeHint = null): void
    {
        $form = [
            'token' => $token,
            'client_id' => $this->config->clientId,
            'client_secret' => $this->config->clientSecret,
        ];

        if (!is_null($tokenTypeHint)) {
            $form['token_type_hint'] = $tokenTypeHint;
        }

        $response = $this->postForm('/cl/api/oauth/revoke', $form, isRetryable: true);

        if ($response->getStatusCode() >= 300) {
            throw self::oauthError($response);
        }
    }

    /**
     * Пользователь отключил интеграцию у вас: отозвать токены и забыть их. Само подключение в Клиентике остаётся —
     * отключить приложение может только владелец компании в разделе «Приложения».
     *
     * @throws OAuthException
     */
    public function disconnect(string $installationKey): void
    {
        $tokens = $this->tokenStorage->get($installationKey);

        if (!is_null($tokens)) {
            $this->revoke($tokens->refreshToken, 'refresh_token');
        }

        $this->tokenStorage->delete($installationKey);
    }

    /**
     * @param array<string, string> $form
     *
     * @throws OAuthException|ApiException
     */
    private function requestTokens(array $form): TokenSet
    {
        // Код и refresh-токен одноразовые: повтор после потерянного ответа только сожжёт их.
        $response = $this->postForm('/cl/api/oauth/token', $form, isRetryable: false);
        $body = Json::decode($response);

        if (
            $response->getStatusCode() >= 300
            || !is_string($body['access_token'] ?? null)
            || !is_string($body['refresh_token'] ?? null)
        ) {
            throw self::oauthError($response);
        }

        $expiresIn = (int) ($body['expires_in'] ?? 3600);

        return new TokenSet(
            $body['access_token'],
            $body['refresh_token'],
            $this->clock->now()->modify("+{$expiresIn} seconds")
        );
    }

    private function fetchInstallation(TokenSet $tokens): Installation
    {
        $response = $this->transport->send('GET', $this->config->apiBaseUrl . '/cl/api/v1/installation', [
            'Authorization' => 'Bearer ' . $tokens->accessToken,
        ]);

        if ($response->getStatusCode() >= 300) {
            throw ErrorMapper::fromResponse($response);
        }

        return Installation::fromArray(Json::decode($response));
    }

    /**
     * @param array<string, string> $form
     */
    private function postForm(string $path, array $form, bool $isRetryable): ResponseInterface
    {
        try {
            return $this->transport->send(
                'POST',
                $this->config->apiBaseUrl . $path,
                ['Content-Type' => 'application/x-www-form-urlencoded'],
                http_build_query($form, '', '&'),
                $isRetryable,
            );
        } catch (TransportException $exception) {
            throw new OAuthException(
                $exception->getMessage(),
                'temporarily_unavailable',
                0,
                $exception,
            );
        }
    }

    private static function oauthError(ResponseInterface $response): OAuthException
    {
        $body = Json::decode($response);
        $status = $response->getStatusCode();

        $error = is_string($body['error'] ?? null)
            ? $body['error']
            : (
                is_string($body['key'] ?? null)
                    ? $body['key']
                    : ($status >= 500 ? 'server_error' : 'invalid_response')
            );

        $message = $body['error_description'] ?? $body['message'] ?? "Сервер авторизации ответил HTTP {$status}";

        return new OAuthException(
            message: is_string($message)
                ? $message
                : $error,
            error: $error,
            statusCode: $status,
        );
    }
}
