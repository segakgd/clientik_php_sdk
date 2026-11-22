<?php

declare(strict_types=1);

namespace Clientik\Sdk\OAuth;

use Random\RandomException;

/**
 * PKCE (RFC 7636), метод S256 — Клиентик принимает только его.
 */
final class Pkce
{
    /**
     * @throws RandomException
     */
    public static function verifier(): string
    {
        return self::base64Url(random_bytes(48));
    }

    public static function challenge(string $verifier): string
    {
        return self::base64Url(hash('sha256', $verifier, true));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
