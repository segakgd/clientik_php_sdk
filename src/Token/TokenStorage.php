<?php

declare(strict_types=1);

namespace Clientik\Sdk\Token;

/**
 * Хранилище токенов подключений. Ключ — id подключения (installation id) строкой; SDK сам сохраняет туда
 * новую пару после каждого обновления токена.
 *
 * Своё хранилище (БД, Redis) — реализуйте этот интерфейс. Храните токены зашифрованными: это доступ к компании.
 */
interface TokenStorage
{
    public function get(string $installationKey): ?TokenSet;

    public function save(string $installationKey, TokenSet $tokens): void;

    public function delete(string $installationKey): void;
}
