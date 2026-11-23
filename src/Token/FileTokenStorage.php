<?php

declare(strict_types=1);

namespace Clientik\Sdk\Token;

use Clientik\Sdk\Exception\ClientikException;
use Exception;
use JsonException;
use Random\RandomException;

/**
 * Хранилище в JSON-файлах (по файлу на подключение, права 0600) — для примеров и небольших приложений на одном
 * сервере. Запись атомарная: через временный файл и rename.
 */
final readonly class FileTokenStorage implements TokenStorage
{
    public function __construct(private string $directory) {}

    /**
     * @throws Exception
     */
    public function get(string $installationKey): ?TokenSet
    {
        $path = $this->path($installationKey);

        if (!is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (!is_array($data) || !isset($data['accessToken'], $data['refreshToken'], $data['expiresAt'])) {
            return null;
        }

        return TokenSet::fromArray($data);
    }

    /**
     * @throws RandomException
     * @throws JsonException
     */
    public function save(string $installationKey, TokenSet $tokens): void
    {
        if (
            !is_dir($this->directory)
            && !mkdir($this->directory, 0700, true)
            && !is_dir($this->directory)
        ) {
            throw new ClientikException("Не удалось создать каталог токенов {$this->directory}");
        }

        $path = $this->path($installationKey);
        $temporaryPath = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        file_put_contents($temporaryPath, json_encode($tokens->toArray(), JSON_THROW_ON_ERROR));
        chmod($temporaryPath, 0600);

        if (!rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new ClientikException("Не удалось сохранить токены в {$path}");
        }
    }

    public function delete(string $installationKey): void
    {
        $path = $this->path($installationKey);

        if (is_file($path)) {
            unlink($path);
        }
    }

    private function path(string $installationKey): string
    {
        return $this->directory . '/' . hash('sha256', $installationKey) . '.json';
    }
}
