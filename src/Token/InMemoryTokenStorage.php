<?php

declare(strict_types=1);

namespace Clientik\Sdk\Token;

/**
 * Хранилище в памяти процесса — для тестов и скриптов.
 */
final class InMemoryTokenStorage implements TokenStorage
{
    /** @var array<string, TokenSet> */
    private array $tokens = [];

    public function get(string $installationKey): ?TokenSet
    {
        return $this->tokens[$installationKey] ?? null;
    }

    public function save(string $installationKey, TokenSet $tokens): void
    {
        $this->tokens[$installationKey] = $tokens;
    }

    public function delete(string $installationKey): void
    {
        unset($this->tokens[$installationKey]);
    }
}
