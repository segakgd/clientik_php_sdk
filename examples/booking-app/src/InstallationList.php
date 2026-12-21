<?php

declare(strict_types=1);

/**
 * Список подключённых компаний примера (в реальном приложении — таблица в БД, привязанная к вашему аккаунту).
 */
final class InstallationList
{
    public function __construct(private readonly string $path) {}

    /**
     * @return array<string, array{companyName: string, isTest: bool, scopes: string[]}>
     */
    public function all(): array
    {
        $data = is_file($this->path) ? json_decode((string) file_get_contents($this->path), true) : [];

        return is_array($data) ? $data : [];
    }

    /**
     * @param string[] $scopes
     */
    public function add(string $installationKey, string $companyName, bool $isTest, array $scopes): void
    {
        $all = $this->all();
        $all[$installationKey] = ['companyName' => $companyName, 'isTest' => $isTest, 'scopes' => $scopes];
        $this->write($all);
    }

    public function remove(string $installationKey): void
    {
        $all = $this->all();
        unset($all[$installationKey]);
        $this->write($all);
    }

    /**
     * @param array<string, mixed> $all
     */
    private function write(array $all): void
    {
        if (!is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0700, true);
        }

        file_put_contents($this->path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
