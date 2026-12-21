<?php

declare(strict_types=1);

/*
 * Пример приложения «Онлайн-запись партнёра» на SDK Клиентика.
 *
 * Настройки — переменные окружения (см. README.md):
 *   CLIENTIK_CLIENT_ID, CLIENTIK_CLIENT_SECRET, CLIENTIK_REDIRECT_URI,
 *   CLIENTIK_BASE_URL (экран согласия), CLIENTIK_API_BASE_URL (API, если на другом адресе),
 *   CLIENTIK_WEBHOOK_SECRET (whsec_…, для вебхуков).
 */

use Clientik\Sdk\Clientik;
use Clientik\Sdk\ClientikConfig;
use Clientik\Sdk\Token\FileTokenStorage;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/src/InstallationList.php';
require __DIR__ . '/src/Html.php';

const VAR_DIR = __DIR__ . '/var';

if (!is_dir(VAR_DIR)) {
    mkdir(VAR_DIR, 0700, true);
}

function env(string $name, ?string $default = null): string
{
    $value = getenv($name);

    if ($value === false || $value === '') {
        if (is_null($default)) {
            throw new RuntimeException("Не задана переменная окружения {$name}");
        }

        return $default;
    }

    return $value;
}

function clientik(): Clientik
{
    static $clientik = null;

    return $clientik ??= new Clientik(
        new ClientikConfig(
            clientId: env('CLIENTIK_CLIENT_ID'),
            clientSecret: env('CLIENTIK_CLIENT_SECRET'),
            redirectUri: env('CLIENTIK_REDIRECT_URI', 'http://localhost:8000/callback'),
            baseUrl: env('CLIENTIK_BASE_URL', 'https://clientik.ru'),
            apiBaseUrl: getenv('CLIENTIK_API_BASE_URL') ?: null,
        ),
        tokenStorage(),
    );
}

function tokenStorage(): FileTokenStorage
{
    return new FileTokenStorage(VAR_DIR . '/tokens');
}

function installations(): InstallationList
{
    return new InstallationList(VAR_DIR . '/installations.json');
}
