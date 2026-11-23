<?php

declare(strict_types=1);

namespace Clientik\Sdk\Tests\Unit\OAuth;

use Clientik\Sdk\Exception\AccessDeniedException;
use Clientik\Sdk\Exception\InvalidStateException;
use Clientik\Sdk\Exception\OAuthException;
use Clientik\Sdk\OAuth\AuthorizationRequest;
use Clientik\Sdk\OAuth\Pkce;
use Clientik\Sdk\Scope;
use Clientik\Sdk\Tests\Support\SdkTestCase;

/**
 * @internal
 */
final class OAuthClientTest extends SdkTestCase
{
    public function testPkceChallengeFollowsRfc7636(): void
    {
        // Пример из RFC 7636, приложение B.
        self::assertSame(
            'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
            Pkce::challenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk'),
        );
    }

    public function testPkceVerifierIsUrlSafeAndLongEnough(): void
    {
        $verifier = Pkce::verifier();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier);
        self::assertNotSame($verifier, Pkce::verifier());
    }

    public function testAuthorizationUrlLeadsToConsentScreenWithPkce(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest(
            [Scope::COMPANY_READ, Scope::APPOINTMENTS_WRITE]
        );

        self::assertStringStartsWith('https://crm.example.com/cl/oauth/authorize?', $request->url);
        parse_str((string) parse_url($request->url, PHP_URL_QUERY), $query);

        self::assertSame([
            'response_type' => 'code',
            'client_id' => 'app_client',
            'redirect_uri' => 'https://partner.example.com/callback',
            'scope' => 'company.read appointments.write',
            'state' => $request->state,
            'code_challenge' => Pkce::challenge($request->codeVerifier),
            'code_challenge_method' => 'S256',
        ], $query);

        self::assertGreaterThanOrEqual(32, strlen($request->state));
    }

    public function testAuthorizationRequestSurvivesSession(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ], state: 'fixed-state');

        $restored = AuthorizationRequest::fromArray($request->toArray());

        self::assertSame('fixed-state', $restored->state);
        self::assertSame($request->codeVerifier, $restored->codeVerifier);
        self::assertSame($request->url, $restored->url);
    }

    public function testCallbackExchangesCodeAndStoresTokensUnderInstallation(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ]);
        $this->queueJson(200, self::tokenResponse('access-new', 'refresh-new'));
        $this->queueJson(200, self::installationResponse(42));

        $connection = $this->clientik->oauth()->handleCallback(['code' => 'auth-code', 'state' => $request->state], $request);

        [$tokenRequest, $installationRequest] = $this->sentRequests();
        self::assertSame('POST', $tokenRequest->getMethod());
        self::assertSame('https://api.example.com/cl/api/oauth/token', (string) $tokenRequest->getUri());
        self::assertSame('application/x-www-form-urlencoded', $tokenRequest->getHeaderLine('Content-Type'));
        self::assertSame([
            'grant_type' => 'authorization_code',
            'client_id' => 'app_client',
            'client_secret' => 'app_secret',
            'redirect_uri' => 'https://partner.example.com/callback',
            'code' => 'auth-code',
            'code_verifier' => $request->codeVerifier,
        ], $this->formOf($tokenRequest));

        self::assertSame('https://api.example.com/cl/api/v1/installation', (string) $installationRequest->getUri());
        self::assertSame('Bearer access-new', $installationRequest->getHeaderLine('Authorization'));

        self::assertSame('42', $connection->installationKey);
        self::assertSame(7, $connection->installation->companyId);
        self::assertSame('access-new', $connection->tokens->accessToken);
        self::assertSame('2026-12-01T11:00:00+00:00', $connection->tokens->expiresAt->format(DATE_ATOM));
        self::assertSame('refresh-new', $this->tokenStorage->get('42')?->refreshToken);
    }

    public function testCallbackRejectsForeignState(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ]);

        $this->expectException(InvalidStateException::class);

        try {
            $this->clientik->oauth()->handleCallback(['code' => 'auth-code', 'state' => 'attacker'], $request);
        } finally {
            self::assertSame([], $this->sentRequests(), 'Код с чужим state не обменивается');
        }
    }

    public function testCallbackReportsRefusal(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ]);

        $this->expectException(AccessDeniedException::class);

        $this->clientik->oauth()->handleCallback(['error' => 'access_denied', 'state' => $request->state], $request);
    }

    public function testCallbackWithoutCodeFails(): void
    {
        $request = $this->clientik->oauth()->createAuthorizationRequest([Scope::COMPANY_READ]);

        $this->expectException(OAuthException::class);

        $this->clientik->oauth()->handleCallback(['state' => $request->state], $request);
    }

    public function testTokenEndpointErrorIsExposed(): void
    {
        $this->queueJson(400, ['error' => 'invalid_grant', 'error_description' => 'Код уже использован', 'message' => 'Код уже использован']);

        try {
            $this->clientik->oauth()->exchangeCode('used-code', 'verifier');
            self::fail('Ожидалась ошибка');
        } catch (OAuthException $exception) {
            self::assertSame('invalid_grant', $exception->error);
            self::assertSame(400, $exception->statusCode);
            self::assertSame('Код уже использован', $exception->getMessage());
        }
    }

    public function testCodeExchangeIsNotRepeatedAfterServerError(): void
    {
        // Код одноразовый: повтор после обрыва не поможет и только запутает ошибкой invalid_grant.
        $this->queueJson(502, null);

        $this->expectException(OAuthException::class);

        try {
            $this->clientik->oauth()->exchangeCode('code', 'verifier');
        } finally {
            self::assertCount(1, $this->sentRequests());
        }
    }

    public function testRefreshSendsRefreshToken(): void
    {
        $this->queueJson(200, self::tokenResponse('access-2', 'refresh-2'));

        $tokens = $this->clientik->oauth()->refresh('refresh-1');

        self::assertSame([
            'grant_type' => 'refresh_token',
            'client_id' => 'app_client',
            'client_secret' => 'app_secret',
            'refresh_token' => 'refresh-1',
        ], $this->formOf($this->lastRequest()));
        self::assertSame('refresh-2', $tokens->refreshToken);
    }

    public function testTokenEndpointRateLimitIsRetried(): void
    {
        $this->queueJson(429, ['message' => 'Слишком много запросов', 'key' => 'rate_limit_exceeded'], ['Retry-After' => '2']);
        $this->queueJson(200, self::tokenResponse());

        $this->clientik->oauth()->refresh('refresh-1');

        self::assertSame([2], $this->sleeper->sleeps);
        self::assertCount(2, $this->sentRequests());
    }

    public function testRevoke(): void
    {
        $this->queueJson(200, null);

        $this->clientik->oauth()->revoke('refresh-1', 'refresh_token');

        self::assertSame('https://api.example.com/cl/api/oauth/revoke', (string) $this->lastRequest()->getUri());
        self::assertSame([
            'token' => 'refresh-1',
            'client_id' => 'app_client',
            'client_secret' => 'app_secret',
            'token_type_hint' => 'refresh_token',
        ], $this->formOf($this->lastRequest()));
    }

    public function testDisconnectRevokesAndForgetsTokens(): void
    {
        $this->storeTokens();
        $this->queueJson(200, null);

        $this->clientik->oauth()->disconnect(self::INSTALLATION_KEY);

        self::assertSame('refresh-1', $this->formOf($this->lastRequest())['token']);
        self::assertNull($this->tokenStorage->get(self::INSTALLATION_KEY));
    }
}
